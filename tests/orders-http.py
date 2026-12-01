"""Isolated acceptance for checkout, manager workflow, SMTP and cleanup. --serve keeps QA site open."""
from pathlib import Path
import http.cookiejar
import json
import os
import re
import secrets
import socketserver
import sqlite3
import subprocess
import sys
import tempfile
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(os.environ.get('COFFEE_TEST_ROOT', Path(__file__).resolve().parents[1])).resolve()
PORT = int(os.environ.get('COFFEE_ORDER_TEST_PORT', '8098' if '--serve' in sys.argv else '8099'))


class SMTP(socketserver.StreamRequestHandler):
    messages = []

    def handle(self):
        self.wfile.write(b'220 test\r\n')
        while line := self.rfile.readline():
            command = line.upper()
            if command.startswith(b'DATA'):
                self.wfile.write(b'354 go\r\n')
                message = b''
                while (line := self.rfile.readline()) != b'.\r\n':
                    if not line:
                        return
                    message += line
                self.messages.append(message)
                self.wfile.write(b'250 ok\r\n')
            elif command.startswith(b'QUIT'):
                self.wfile.write(b'221 bye\r\n')
                return
            else:
                self.wfile.write(b'250 ok\r\n')


def run():
    with tempfile.TemporaryDirectory(prefix='coffee-orders-') as directory:
        env = dict(os.environ, APP_DATA_DIR=directory, APP_UPLOAD_DIR=str(Path(directory) / 'media'), APP_PASSWORD_HIBP='0', APP_MAIL_CONFIG=str(Path(directory) / 'mail.php'))

        def php(*args, input=None):
            result = subprocess.run(['php', '-d', 'extension=zip', '-d', 'extension=gd', *args], cwd=ROOT, env=env, input=input, text=True, capture_output=True)
            assert result.returncode == 0, result.stderr + result.stdout
            return result.stdout

        php('bin/migrate.php')
        php('bin/migrate.php')
        php('bin/create-admin.php', 'ordertest', input='QA-orders-L9!temporary-G7!only')
        db = sqlite3.connect(str(Path(directory) / 'site.sqlite'))
        def settings(key, value):
            db.execute('INSERT OR REPLACE INTO settings(name,payload) VALUES(?,?)', (key, json.dumps(value, ensure_ascii=False)))
            db.commit()
        settings('orders', dict(pause_message='Приём приостановлен', enabled=1, minimum=0, cutoff=0, horizon=30, company='Тестовое ИП', inn='000000000000', privacy_email='privacy@example.test'))
        delivery = json.loads(db.execute("SELECT payload FROM settings WHERE name='delivery'").fetchone()[0])
        delivery.update(fee=200, zone='Екатеринбург')
        settings('delivery', delivery)
        for row in db.execute("SELECT id,payload FROM records WHERE kind='hours'").fetchall():
            data = json.loads(row[1]); data.update(opens='00:00', closes='23:59', closed=0)
            db.execute("UPDATE records SET payload=? WHERE kind='hours' AND id=?", (json.dumps(data), row[0]))
        db.commit()
        log = open(Path(directory) / 'server.log', 'w')
        server = subprocess.Popen(['php', '-d', 'extension=gd', '-d', 'extension=zip', '-S', f'localhost:{PORT}', 'router.php'], cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=log)
        client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        manager = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        def request(path, data=None, opener=client, files=None):
            body = urllib.parse.urlencode(data).encode() if data is not None else None
            headers = {}
            if files:
                boundary = 'orders-' + secrets.token_hex(12)
                chunks = []
                for key, value in data.items():
                    chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
                for key, content in files.items():
                    chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"; filename="backup.sqlite"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode() + content + b'\r\n')
                chunks.append(f'--{boundary}--\r\n'.encode())
                body = b''.join(chunks); headers['Content-Type'] = 'multipart/form-data; boundary=' + boundary
            try:
                response = opener.open(urllib.request.Request(f'http://localhost:{PORT}{path}', body, headers), timeout=10)
            except urllib.error.HTTPError as error:
                response = error
            return response.status, response.read().decode(), response.headers
        def field(html, name):
            match = re.search(r'name="' + re.escape(name) + r'" value="([^"]*)"', html)
            assert match, name
            return match[1]
        try:
            for _ in range(50):
                try:
                    request('/checkout'); break
                except OSError:
                    time.sleep(.1)
            status, html, headers = request('/checkout')
            assert status == 200 and 'no-store' in headers['Cache-Control']
            csrf = field(html, 'csrf')
            assert request('/checkout', dict(csrf='wrong', action='cart'))[0] == 403
            data = dict(csrf=csrf, action='cart', receiving='delivery', **{'quantities[americano]': '2'})
            status, html, _ = request('/checkout', data)
            assert status == 200 and 'checkout-details' in html
            post = dict(csrf=csrf, action='place', request_key=field(html, 'request_key'), fingerprint=field(html, 'fingerprint'), first_name='Тест', phone='+7 900 123-45-67', street='Ленина', house='1', email='client@example.test', consent='1')
            bad = dict(post, street='')
            assert request('/checkout', bad)[0] == 422
            status, html, _ = request('/checkout', post)
            assert status == 200 and 'VP-000001' in html, html
            assert 'Статус заявки:' in html and 'В обработке' in html and 'id="order-summary"' in html
            assert 'Американо' in html and 'Ленина' in html and '580 ₽' in html
            assert 'action="/checkout"' not in html and 'name="first_name"' not in html and 'Вернуться в кофейню' in html
            assert request('/checkout', post)[0] == 200
            assert db.execute('SELECT COUNT(*) FROM orders').fetchone()[0] == 1
            customer = json.loads(db.execute('SELECT customer FROM orders').fetchone()[0])
            assert customer['street'] == 'Ленина' and customer['house'] == '1'
            assert db.execute('SELECT total FROM orders').fetchone()[0] == 580
            db.execute('UPDATE order_attempts SET attempts=20'); db.commit()
            _, limited_html, _ = request('/checkout', data)
            limited_post = dict(post, request_key=field(limited_html, 'request_key'), fingerprint=field(limited_html, 'fingerprint'))
            assert request('/checkout', limited_post)[0] == 429
            db.execute('DELETE FROM order_attempts'); db.commit()
            saved_hours = db.execute("SELECT id,payload FROM records WHERE kind='hours'").fetchall()
            for hour_id, payload in saved_hours:
                closed_hours = json.loads(payload); closed_hours['closed'] = 1
                db.execute("UPDATE records SET payload=? WHERE kind='hours' AND id=?", (json.dumps(closed_hours), hour_id))
            db.commit()
            closed_page = request('/checkout')[1]
            assert 'checkout-availability' in closed_page and 'кофейня закрыта' in closed_page
            assert 'disabled aria-describedby="checkout-availability"' in closed_page
            availability_status, availability_body, availability_headers = request('/orders/availability')
            assert availability_status == 200 and json.loads(availability_body)['available'] is False
            assert 'no-store' in availability_headers['Cache-Control']
            assert 'data-order-available="0"' in request('/')[1]
            assert request('/checkout', limited_post)[0] == 422
            for hour_id, payload in saved_hours:
                db.execute("UPDATE records SET payload=? WHERE kind='hours' AND id=?", (payload, hour_id))
            db.commit()
            assert db.execute('SELECT COUNT(*) FROM orders').fetchone()[0] == 1
            assert json.loads(request('/orders/availability')[1])['available'] is True
            stranger = urllib.request.build_opener()
            assert request('/order-success', opener=stranger)[0] == 404
            assert 'Вход в админку' in request('/admin/orders', opener=stranger)[1]
            login = request('/admin/login', opener=manager)[1]
            status, _, _ = request('/admin/login', dict(csrf=field(login, 'csrf'), username='ordertest', password='QA-orders-L9!temporary-G7!only'), opener=manager)
            assert status == 200
            html = request('/admin/orders?id=1', opener=manager)[1]
            admin_csrf = field(html, 'csrf')
            base = dict(csrf=admin_csrf, version='1', action='status', status='contacted')
            assert request('/admin/orders?id=1', base, manager)[0] == 200
            assert request('/admin/orders?id=1', base, manager)[0] == 409
            assert 'Текущий статус: Связались с клиентом' in request('/admin/orders?id=1', base, manager)[1]
            assert db.execute('SELECT version FROM orders').fetchone()[0] == 2
            assert request('/admin/orders?id=1', dict(csrf=admin_csrf, version=2, action='cancel', cancel_confirm=1, reason=''), manager)[0] == 422
            edit = dict(csrf=admin_csrf, version='2', action='edit', first_name='Тест', phone='+79001234567', street='Ленина', house='2', email='client@example.test', **{'quantities[americano]': '3'})
            assert request('/admin/orders?id=1', edit, manager)[0] == 200
            assert db.execute('SELECT total FROM orders').fetchone()[0] == 770
            assert 'data-order-board' in request('/admin/orders?board=1', opener=manager)[1]
            assert request('/admin/orders/move', dict(csrf=admin_csrf, id=1, version=3, status='processing'), manager)[0] == 200
            assert request('/admin/orders/move', dict(csrf=admin_csrf, id=1, version=4, status='courier'), manager)[0] == 409
            assert db.execute('SELECT status FROM orders WHERE id=1').fetchone()[0] == 'processing'
            assert request('/admin/orders/count', opener=manager)[0] == 200
            with socketserver.TCPServer(('127.0.0.1', 0), SMTP) as smtp:
                threading.Thread(target=smtp.serve_forever, daemon=True).start()
                Path(directory, 'smtp.json').write_text(json.dumps(dict(host='127.0.0.1', port=smtp.server_address[1], security='none', username='', password='', **{'from': 'coffee@example.test', 'manager': 'manager@example.test'})))
                php('bin/send-order-mail.php')
                assert len(SMTP.messages) == 2
                assert db.execute("SELECT COUNT(*) FROM order_mail_queue WHERE state='sent'").fetchone()[0] == 2
                php('bin/send-order-mail.php')
                assert len(SMTP.messages) == 2
                mail_form = dict(csrf=admin_csrf, action='save', enabled='1', from_name='Вкусный повод', preset='custom', host='127.0.0.1', port=smtp.server_address[1], security='none', username='', password='qa-config-secret', manager='manager@example.test', **{'from': 'coffee@example.test'})
                assert request('/admin/smtp', mail_form, manager)[0] == 200
                assert Path(directory, 'mail.php').is_file()
                assert 'qa-config-secret' not in request('/admin/smtp', opener=manager)[1]
                assert request('/admin/smtp', dict(csrf=admin_csrf, action='test', recipient='another@example.test'), manager)[0] == 200
                assert len(SMTP.messages) == 3
                assert b'To: <another@example.test>' in SMTP.messages[-1]
                assert b'From: =?UTF-8?B?' in SMTP.messages[-1]
                mail_html = request('/admin/smtp', opener=manager)[1]
                assert re.search(r'admin__nav-link[^>]*href="/admin/smtp"[^>]*aria-current="page"', mail_html)
                assert 'Пароль сохранён' in mail_html
                assert request('/admin/smtp', dict(mail_form, csrf='invalid'), manager)[0] == 403
                assert request('/admin/smtp', dict(csrf=admin_csrf, action='test', recipient='bad'), manager)[0] == 422
                assert len(SMTP.messages) == 3
                assert request('/admin/smtp', dict(mail_form, security='none', host='example.test'), manager)[0] == 422
                assert request('/admin/smtp', dict(mail_form, preset='yandex', username='sender@example.test'), manager)[0] == 422
                assert request('/admin/smtp', dict(mail_form, enabled='0', password=''), manager)[0] == 200
                assert php('-r', "require 'app/core/bootstrap.php'; echo smtpSettings()['password'];") == 'qa-config-secret'
                # При выключенных письмах worker не расходует попытки; тестовое письмо доступно.
                db.execute("UPDATE order_mail_queue SET state='pending',attempts=0"); db.commit()
                php('bin/send-order-mail.php')
                assert len(SMTP.messages) == 3
                assert db.execute('SELECT MAX(attempts) FROM order_mail_queue').fetchone()[0] == 0
                assert request('/admin/smtp', dict(csrf=admin_csrf, action='test', recipient='test@example.test'), manager)[0] == 200
                assert len(SMTP.messages) == 4
                assert request('/admin/smtp', dict(mail_form, password=''), manager)[0] == 200
                php('bin/send-order-mail.php')
                assert len(SMTP.messages) == 6
                Path(directory, 'mail.php').unlink()
                smtp.shutdown()
            # SMTP failure leaves order intact and increments retry counter.
            db.execute("UPDATE order_mail_queue SET state='pending',next_attempt=0"); db.commit()
            Path(directory, 'smtp.json').write_text(json.dumps(dict(host='127.0.0.1', port=1, security='none', **{'from': 'coffee@example.test', 'manager': 'manager@example.test'})))
            php('bin/send-order-mail.php')
            assert db.execute('SELECT COUNT(*) FROM orders').fetchone()[0] == 1
            assert db.execute('SELECT MAX(attempts) FROM order_mail_queue').fetchone()[0] == 2
            assert db.execute("SELECT COUNT(*) FROM order_events WHERE actor='system'").fetchone()[0] >= 1
            snapshot = php('-r', 'require "app/core/bootstrap.php"; $p=createBackup(false); validateBackupDatabase($p,[]); echo $p;').strip()
            backup = Path(snapshot).read_bytes()
            assert b'qa-config-secret' not in backup
            db.execute('UPDATE orders SET version=version+1'); db.commit()
            restore = dict(csrf=admin_csrf, action='restore', confirm_restore=1)
            assert request('/admin/backups', restore, manager, {'backup': backup})[0] == 422
            restore['confirm_orders_rollback'] = 1
            db.close()
            restored_status, restored_html, _ = request('/admin/backups', restore, manager, {'backup': backup})
            assert restored_status == 200, re.findall(r'<p class="admin__message"[^>]*>(.*?)</p>', restored_html)
            db.close(); db = sqlite3.connect(str(Path(directory) / 'site.sqlite'))
            assert db.execute('SELECT COUNT(*) FROM order_mail_queue').fetchone()[0] == 0
            # Customer cancellation uses only the owner's session and the current new version.
            def customer_order():
                owner = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                checkout = request('/checkout', opener=owner)[1]
                token = field(checkout, 'csrf')
                cart = request('/checkout', dict(csrf=token, action='cart', receiving='pickup', **{'quantities[americano]': 2}), owner)[1]
                success = request('/checkout', dict(csrf=token, action='place', request_key=field(cart, 'request_key'), fingerprint=field(cart, 'fingerprint'), first_name='Отмена тест', phone='+79001234567', consent=1), owner)[1]
                number = int(re.search(r'<h1>Заказ VP-([0-9]+)', success).group(1))
                return owner, number, dict(csrf=field(success, 'csrf'), order_id=field(success, 'order_id'), version=field(success, 'version'), cancel_confirm=1, reason='Заказ оформлен ошибочно')
            owner, cancel_id, cancel_post = customer_order()
            assert request('/order-success/cancel', dict(cancel_post, csrf='wrong'), owner)[0] == 403
            assert request('/order-success/cancel', dict(cancel_post, reason='   '), owner)[0] == 422
            assert request('/order-success/cancel', dict(cancel_post, reason='я' * 1001), owner)[0] == 422
            assert request('/order-success/cancel', dict(cancel_post, cancel_confirm=0), owner)[0] == 422
            assert request('/order-success/cancel', dict(cancel_post, version=999), owner)[0] == 409
            stranger = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
            stranger_csrf = field(request('/checkout', opener=stranger)[1], 'csrf')
            assert request('/order-success/cancel', dict(cancel_post, csrf=stranger_csrf), stranger)[0] == 404
            assert db.execute('SELECT status FROM orders WHERE id=?', (cancel_id,)).fetchone()[0] == 'new'
            status, cancelled, _ = request('/order-success/cancel', cancel_post, owner)
            assert status == 200 and 'отменён</h1>' in cancelled and 'id="order-summary"' in cancelled
            assert 'data-customer-cancel-open' not in cancelled and 'action="/order-success/cancel"' not in cancelled
            assert db.execute('SELECT status,version FROM orders WHERE id=?', (cancel_id,)).fetchone() == ('cancelled', 2)
            assert db.execute('SELECT finished_at FROM orders WHERE id=?', (cancel_id,)).fetchone()[0]
            assert db.execute("SELECT actor,message FROM order_events WHERE order_id=? ORDER BY id DESC LIMIT 1", (cancel_id,)).fetchone() == ('customer', 'Клиент отменил заказ: Новый → Отменён. Причина: Заказ оформлен ошибочно')
            assert request('/order-success/cancel', cancel_post, owner)[0] == 409
            assert request('/order-success/cancel', dict(cancel_post, version=2), owner)[0] == 409
            assert db.execute("SELECT COUNT(*) FROM order_events WHERE order_id=? AND message LIKE 'Клиент отменил%'", (cancel_id,)).fetchone()[0] == 1
            owner, active_id, active_post = customer_order()
            assert request('/order-success/cancel', dict(active_post, order_id=cancel_id), owner)[0] == 404
            login_page = request('/admin/login', opener=manager)[1]
            assert request('/admin/login', dict(csrf=field(login_page, 'csrf'), username='ordertest', password='QA-orders-L9!temporary-G7!only'), manager)[0] == 200
            current_csrf = field(request('/admin/orders?id=' + str(active_id), opener=manager)[1], 'csrf')
            moved = request('/admin/orders/move', dict(csrf=current_csrf, id=active_id, version=1, status='contacted'), manager)
            assert moved[0] == 200 and json.loads(moved[1])['version'] == 2
            conflict = request('/order-success/cancel', active_post, owner)
            assert conflict[0] == 409, (conflict[0], db.execute('SELECT status,version FROM orders WHERE id=?', (active_id,)).fetchone(), active_post['version'])
            assert request('/order-success/cancel', dict(active_post, version=2), owner)[0] == 409
            active_page = request('/order-success', opener=owner)[1]
            assert 'Для отмены свяжитесь с кофейней' in active_page and 'href="tel:' in active_page
            assert 'data-customer-cancel-open' not in active_page
            if '--serve' in sys.argv:
                print(f'QA_READY http://localhost:{PORT} user=ordertest password=QA-orders-L9!temporary-G7!only', flush=True)
                while True:
                    time.sleep(1)
            db.execute("UPDATE orders SET status='cancelled',finished_at='2026-01-01 00:00:00'"); db.commit()
            os.utime(snapshot, (time.time() - 120 * 86400, time.time() - 120 * 86400))
            php('bin/cleanup-orders.php')
            assert not Path(snapshot).exists(), 'Expired backup with contacts must be removed'
            assert db.execute('SELECT anonymized,customer FROM orders').fetchone() == (1, '{}')
            assert db.execute('SELECT COUNT(*) FROM order_events').fetchone()[0] == 0
            assert db.execute('SELECT COUNT(*) FROM order_mail_queue').fetchone()[0] == 0
            # Reintroduce the old active snapshot: the external erasure registry must clear it again.
            login = request('/admin/login', opener=manager)[1]
            request('/admin/login', dict(csrf=field(login, 'csrf'), username='ordertest', password='QA-orders-L9!temporary-G7!only'), manager)
            html = request('/admin/backups', opener=manager)[1]
            restore['csrf'] = field(html, 'csrf')
            db.close()
            restored_status, restored_html, _ = request('/admin/backups', restore, manager, {'backup': backup})
            assert restored_status == 200, re.findall(r'<p class="admin__message"[^>]*>(.*?)</p>', restored_html)
            db.close(); db = sqlite3.connect(str(Path(directory) / 'site.sqlite'))
            assert db.execute('SELECT anonymized,customer,status FROM orders').fetchone() == (1, '{}', 'cancelled')
            log.flush()
            assert 'Fatal error' not in Path(directory, 'server.log').read_text()
            print('PASS: checkout/address/CSRF/idempotency/privacy/admin/edit/conflict/board/SMTP/retries/backup/cleanup')
        finally:
            server.terminate(); server.wait(); db.close(); log.close()


if __name__ == '__main__':
    run()
