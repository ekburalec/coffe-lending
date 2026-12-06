"""Проверка двух ZIP в отдельной копии: ни исходная БД, ни сами архивы не изменяются."""
from contextlib import closing
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
import zipfile

ROOT = Path(__file__).resolve().parents[1]
package = Path(sys.argv[1]).resolve()
with zipfile.ZipFile(package / '01-site.zip') as site_zip, zipfile.ZipFile(package / '02-initial-data.zip') as data_zip:
    code = set(site_zip.namelist())
    initial = set(data_zip.namelist())
    assert 'index.php' in code and '.htaccess' in code and '.user.ini' in code
    assert not any(name.startswith('public_html/') for name in code)
    assert not any(name.endswith(('.sqlite', '.zip')) for name in code)
    assert initial == {'config/admin.php', 'data/site.sqlite'}
    assert 'config/admin.php' not in code
    assert {'data/.htaccess', 'uploads/.htaccess', 'config/admin-fields.php', 'config/deploy.php', 'config/test-site.php'} <= code
    rules = site_zip.read('.htaccess').decode()
    assert '|data|uploads|' in rules
    assert site_zip.read('data/.htaccess').strip() == b'Require all denied'
    assert site_zip.read('uploads/.htaccess').strip() == b'Require all denied'
    with tempfile.TemporaryDirectory(prefix='hosting-qa-', dir=ROOT / 'var') as work:
        tree = Path(work).resolve()
        assert tree.is_relative_to((ROOT / 'var').resolve())
        public = tree / 'public_html'
        for archive, destination in [(site_zip, public), (data_zip, public)]:
            assert all((destination / name).resolve().is_relative_to(destination) for name in archive.namelist())
            archive.extractall(destination)
        database = public / 'data/site.sqlite'

        def sql(statement, args=()):
            with closing(sqlite3.connect(database)) as db, db:
                return db.execute(statement, args).fetchall()

        assert sql('SELECT COUNT(*) FROM admins')[0][0] == 1
        assert sql('SELECT COUNT(*) FROM orders')[0][0] == 0
        assert sql('SELECT COUNT(*) FROM order_mail_queue')[0][0] == 0
        assert sql('SELECT COUNT(*) FROM login_attempts')[0][0] == 0
        settings = json.loads(sql("SELECT payload FROM settings WHERE name='orders'")[0][0])
        assert settings['enabled'] == 1 and settings['local_demo'] == 1
        with closing(sqlite3.connect(ROOT / 'var/site.sqlite')) as original:
            assert original.execute('SELECT username,password_hash FROM admins').fetchall() == sql('SELECT username,password_hash FROM admins')
            assert original.execute('SELECT * FROM records ORDER BY kind,id').fetchall() == sql('SELECT * FROM records ORDER BY kind,id')
        for payload, in sql('SELECT payload FROM records'):
            record = json.loads(payload)
            image = record.get('image', '')
            if image.startswith('assets/img/uploads/'):
                assert (public / 'uploads' / Path(image).name).is_file()
            elif image.startswith('assets/img/'):
                assert (public / image).is_file()
        env = dict(os.environ, APP_MIGRATION_MAIL='0', APP_PASSWORD_HIBP='0')
        for key in ['APP_DATA_DIR', 'APP_UPLOAD_DIR', 'APP_MAIL_CONFIG']:
            env.pop(key, None)
        check = subprocess.run(['php', '-d', 'extension=zip', '-d', 'extension=gd', 'hosting-check.php'], cwd=public, env=env, capture_output=True, text=True)
        assert check.returncode == 0 and 'не выполнено' not in check.stdout
        # Настройки часов меняются только в QA-копии, опубликованные ZIP сохраняют исходный график.
        sql("UPDATE records SET payload=json_set(payload,'$.opens','00:00','$.closes','00:00','$.closed',0) WHERE kind='hours'")
        settings.update(cutoff=0, minimum=0)
        sql("UPDATE settings SET payload=? WHERE name='orders'", (json.dumps(settings, ensure_ascii=False),))
        password = secrets.token_urlsafe(24)
        reset = subprocess.run(['php', 'bin/create-admin.php', 'hostingtest', '--reset'], cwd=public, env=env, input=password, capture_output=True, text=True)
        assert reset.returncode == 0, reset.stderr
        host = re.search(r"'test_host' => '([^']+)'", (public / 'config/admin.php').read_text(encoding='utf-8')).group(1)
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        log = open(tree / 'server.log', 'w', encoding='utf-8')
        server = subprocess.Popen(['php', '-d', 'extension=zip', '-d', 'extension=gd', '-S', f'127.0.0.1:{port}', 'router.php'], cwd=public, env=env, stdout=log, stderr=log)
        client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

        def request(path, fields=None, hostname=host):
            body = urllib.parse.urlencode(fields).encode() if fields is not None else None
            req = urllib.request.Request(f'http://127.0.0.1:{port}{path}', body, {'Host': hostname})
            try:
                response = client.open(req, timeout=15)
            except urllib.error.HTTPError as error:
                response = error
            return response.status, response.read().decode()

        def token(body):
            return re.search(r'name="csrf" value="([a-f0-9]+)"', body).group(1)

        try:
            for attempt in range(50):
                try:
                    status, body = request('/')
                    break
                except urllib.error.URLError:
                    time.sleep(.1)
            assert status == 200 and 'noindex' in body
            assert 'Disallow: /' in request('/robots.txt')[1] and request('/sitemap.xml')[0] == 404
            assert json.loads(request('/orders/availability')[1])['available']
            assert not json.loads(request('/orders/availability', hostname='another.example')[1])['available']
            body = request('/checkout')[1]
            assert 'Тестовый сайт' in body
            csrf = token(body)
            status, quote = request('/checkout', {'csrf': csrf, 'action': 'cart', 'receiving': 'pickup', 'quantities[americano]': 2})
            assert status == 200 and 'name="fingerprint"' in quote
            key = re.search(r'name="request_key" value="([a-f0-9]+)"', quote).group(1)
            fingerprint = re.search(r'name="fingerprint" value="([a-f0-9]+)"', quote).group(1)
            status, confirmation = request('/checkout', {'csrf': csrf, 'action': 'place', 'receiving': 'pickup', 'request_key': key, 'fingerprint': fingerprint, 'first_name': 'Тест', 'phone': '+7 900 000-00-00', 'consent': '1'})
            assert status == 200 and 'Это тестовый заказ' in confirmation, confirmation[-1500:]
            assert sql('SELECT COUNT(*) FROM orders')[0][0] == 1
            assert sql('SELECT COUNT(*) FROM order_mail_queue')[0][0] == 0
            body = request('/admin/login')[1]
            status, admin = request('/admin/login', {'csrf': token(body), 'username': 'hostingtest', 'password': password})
            assert status == 200 and 'Панель управления' in admin
            assert request('/admin/orders')[0] == 200 and request('/admin/updates')[0] == 200
            for path in ['/config/admin.php', '/config/seed.json', '/data/site.sqlite', '/data/mail.php', '/uploads/probe.php']:
                assert request(path)[0] == 404
            # Повторный ZIP кода сохраняет аккаунт, заказы, конфиг и настроенную почту.
            mail = public / 'data/mail.php'
            smtp_page = request('/admin/smtp')[1]
            status, smtp_page = request('/admin/smtp', {'csrf': token(smtp_page), 'action': 'save', 'preset': 'custom', 'host': 'smtp.example.test', 'port': '587', 'security': 'starttls', 'username': 'qa@example.test', 'password': 'qa-preserve-only', 'from': 'qa@example.test', 'manager': 'manager@example.test', 'from_name': 'QA'})
            assert status == 200 and 'Настройки почты сохранены' in smtp_page
            assert mail.is_file() and not (public / 'config/mail.php').exists()
            saved_mail = mail.read_bytes()
            saved_config = (public / 'config/admin.php').read_bytes()
            site_zip.extractall(public)
            assert mail.read_bytes() == saved_mail
            assert (public / 'config/admin.php').read_bytes() == saved_config
            assert sql('SELECT COUNT(*) FROM orders')[0][0] == 1
            assert request('/admin/orders')[0] == 200
            # noindex и отдельный флаг обязательны даже на правильном домене.
            deploy = public / 'config/admin.php'
            saved = deploy.read_bytes()
            deploy.write_bytes(saved.replace(b"'noindex' => true", b"'noindex' => false"))
            assert not json.loads(request('/orders/availability')[1])['available']
            deploy.write_bytes(saved)
            (public / 'config/test-site.php').unlink()
            assert not json.loads(request('/orders/availability')[1])['available']
            print('PASS: two-archive separation, original admin/content/photos, no historical orders/secrets, host/noindex guards, test checkout, login, private data and health check')
        finally:
            server.terminate()
            server.wait(timeout=10)
            log.close()
