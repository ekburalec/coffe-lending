"""Изолированная приёмка первого запроса, SQL-журнала, SMTP и staging-восстановления."""
import concurrent.futures
from contextlib import closing
import email
from email import policy
import http.cookiejar
import json
import os
from pathlib import Path
import re
import runpy
import secrets
import shutil
import socket
import socketserver
import sqlite3
import subprocess
import tempfile
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

WORKSPACE = Path(__file__).resolve().parents[1]
ROOT = Path(os.environ.get('COFFEE_TEST_ROOT', WORKSPACE)).resolve()


def run():
    (WORKSPACE / 'var').mkdir(exist_ok=True)
    smtp_handler = runpy.run_path(str(WORKSPACE / 'tests/orders-http.py'))['SMTP']
    smtp_handler.messages = []
    with tempfile.TemporaryDirectory(prefix='migration-recovery-', dir=WORKSPACE / 'var') as work, socketserver.TCPServer(('127.0.0.1', 0), smtp_handler) as smtp:
        temporary = Path(work).resolve()
        assert temporary.is_relative_to((WORKSPACE / 'var').resolve())
        thread = threading.Thread(target=smtp.serve_forever, daemon=True)
        thread.start()
        source = temporary / 'site'
        source.mkdir()
        for folder in ['app', 'bin', 'config', 'templates', 'assets']:
            shutil.copytree(ROOT / folder, source / folder)
        for name in ['index.php', 'router.php']:
            shutil.copy2(ROOT / name, source / name)
        # Временные тестовые версии не являются файлами исходного релиза.
        (source / 'config/migration-release.php').unlink(missing_ok=True)
        data = temporary / 'data'
        mail = temporary / 'mail.php'
        mail.write_text("<?php return ['enabled'=>false,'host'=>'127.0.0.1','port'=>%d,'security'=>'none','from'=>'site@local.test','manager'=>'manager@local.test'];" % smtp.server_address[1], encoding='utf-8')
        env = dict(os.environ, APP_DATA_DIR=str(data), APP_UPLOAD_DIR=str(data / 'media'), APP_MAIL_CONFIG=str(mail), APP_PASSWORD_HIBP='0')
        env.pop('APP_MIGRATION_MAIL', None)

        def cli(*args, input=None):
            return subprocess.run(['php', '-d', 'extension=zip', *args], cwd=source, env=env, input=input, text=True, capture_output=True)

        def sql(statement, args=()):
            with closing(sqlite3.connect(data / 'site.sqlite')) as db, db:
                return db.execute(statement, args).fetchall()

        def version():
            return sql('SELECT MAX(version) FROM schema_version')[0][0]

        def history():
            return [json.loads(row[0]) for row in sql("SELECT details FROM migration_log WHERE entry_type='package' ORDER BY rowid")]

        def migration(number, code):
            (source / 'app/migrations' / f'{number:03d}-test.php').write_text("<?php return ['version'=>%d,'title'=>'Test %d','description'=>'Fixture update','up'=>function(PDO $pdo,array $seed):void {%s}];" % (number, number, code), encoding='utf-8')

        assert cli('bin/migrate.php').returncode == 0
        assert version() == 9 and not history(), 'Empty install does not manufacture migration history'
        password = secrets.token_urlsafe(24)
        assert cli('bin/create-admin.php', 'testadmin', input=password).returncode == 0
        sql('DELETE FROM schema_version WHERE version=9')
        sql('DROP TABLE migration_log')
        sql('DROP TABLE migration_state')
        sql("UPDATE settings SET payload=json_set(payload,'$.city','Авторский город') WHERE name='contacts'")
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        log = open(temporary / 'server.log', 'w', encoding='utf-8')
        server = subprocess.Popen(['php', '-d', 'extension=zip', '-d', 'display_errors=0', '-S', f'127.0.0.1:{port}', 'router.php'], cwd=source, env=env, stdout=log, stderr=log)
        client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

        def request(path, fields=None, file=None, opener=None):
            body = urllib.parse.urlencode(fields).encode() if fields is not None else None
            headers = {}
            if file:
                boundary = 'migration-' + secrets.token_hex(12)
                pieces = []
                for key, value in (fields or {}).items():
                    pieces.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
                pieces.append(f'--{boundary}\r\nContent-Disposition: form-data; name="backup"; filename="old.sqlite"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode() + file + b'\r\n')
                pieces.append(f'--{boundary}--\r\n'.encode())
                body = b''.join(pieces)
                headers['Content-Type'] = 'multipart/form-data; boundary=' + boundary
            req = urllib.request.Request(f'http://127.0.0.1:{port}{path}', body, headers)
            try:
                response = (opener or client).open(req, timeout=30)
            except urllib.error.HTTPError as error:
                response = error
            return response.status, response.read(), response.headers

        def token(body):
            return re.search(rb'name="csrf" value="([a-f0-9]+)"', body).group(1).decode()

        def login():
            body = request('/admin/login')[1]
            return request('/admin/login', {'csrf': token(body), 'username': 'testadmin', 'password': password})[1]

        try:
            for attempt in range(60):
                try:
                    status, body, _ = request('/')
                    break
                except urllib.error.URLError:
                    time.sleep(.1)
            assert status == 200 and version() == 9, 'Anonymous first request upgrades before rendering'
            assert len(history()) == 1 and history()[0]['status'] == 'success'
            assert len(smtp_handler.messages) == 1
            event = history()[0]
            backup = data / 'backups' / event['backup']
            old_copy = backup.read_bytes()
            assert event['backup'].startswith('before-migrate-v8-to-v9-') and event['duration_ms'] >= 0
            assert 'Авторский город' == json.loads(sql("SELECT payload FROM settings WHERE name='contacts'")[0][0])['city']
            body = login()
            assert b'data-migration-notice' in body
            body = request('/admin/updates')[1]
            assert request('/admin/updates/read', {'csrf': 'bad', 'run_id': event['id']})[0] == 403
            assert b'data-migration-notice' in request('/admin/edit?section=contacts')[1]
            request('/admin/updates/read', {'csrf': token(body), 'run_id': event['id']})
            assert sql('SELECT read_at FROM migration_log WHERE id=?', (event['id'],))[0][0]
            assert b'data-migration-notice' not in request('/admin')[1]
            status, downloaded, _ = request('/admin/backups', {'csrf': token(body), 'action': 'download', 'filename': event['backup']})
            assert status == 200 and downloaded == old_copy
            # Первый POST тоже обновляет схему до бизнес-контроллера, не создавая заказ дважды.
            sql('DELETE FROM schema_version WHERE version=9')
            orders_before = sql('SELECT COUNT(*) FROM orders')[0][0]
            assert request('/checkout', {'csrf': 'bad'})[0] == 403 and version() == 9
            assert sql('SELECT COUNT(*) FROM orders')[0][0] == orders_before

            schema = source / 'config/orders-schema.sql'
            schema.write_text(schema.read_text(encoding='utf-8').replace('version INTEGER NOT NULL DEFAULT 1\n', "version INTEGER NOT NULL DEFAULT 1,\n    test_note TEXT DEFAULT ''\n"), encoding='utf-8')
            migration(10, "addMigrationColumn($pdo,'orders','test_note',\"TEXT DEFAULT ''\");")
            migration(11, "throw new RuntimeException('Deliberate fixture error');")
            before_failure_mail = len(smtp_handler.messages)
            status, public_error, headers = request('/')
            assert status == 503 and b'Deliberate fixture error' not in public_error
            assert headers['Cache-Control'] == 'no-store' and headers['Retry-After']
            assert version() == 9 and history()[-1]['status'] == 'failed'
            assert not any(row[1] == 'test_note' for row in sql('PRAGMA table_info(orders)'))
            before = len(history())
            copies = len(list((data / 'backups').glob('before-migrate-*.sqlite')))
            assert request('/')[0] == 503 and len(history()) == before
            assert len(list((data / 'backups').glob('before-migrate-*.sqlite'))) == copies
            assert len(smtp_handler.messages) == before_failure_mail + 1
            assert request('/admin/orders')[0] == 503
            assert request('/admin/password', {'csrf': token(body)})[0] == 503
            assert request('/admin/orders/count')[0] == 503
            body = request('/admin/updates')[1]
            assert b'Deliberate fixture error' in body
            assert request('/admin/backups')[0] == 200
            assert request('/admin/updates', {'csrf': 'bad'})[0] == 403
            request('/admin/updates', {'csrf': token(body)})
            assert len(history()) == before + 1 and version() == 9, 'Explicit retry is one new attempt'
            migration(11, '')
            assert request('/')[0] == 200 and version() == 11, 'Corrected fingerprint retries without admin'
            assert any('orders.test_note' in change for change in history()[-1]['changes'])
            bodies = [email.message_from_bytes(message, policy=policy.default).get_content() for message in smtp_handler.messages]
            assert any('Deliberate fixture error' in message for message in bodies)
            assert any('orders.test_note' in message and '/admin/updates' in message for message in bodies)

            migration(12, "usleep(250000); $pdo->exec(\"UPDATE settings SET payload=json_set(payload,'$.city',json_extract(payload,'$.city') || '-once') WHERE name='contacts'\");")
            before = len(history())
            with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
                results = list(pool.map(lambda _: cli('bin/migrate.php'), range(2)))
            assert all(result.returncode == 0 for result in results)
            assert len(history()) == before + 1 and version() == 12
            assert json.loads(sql("SELECT payload FROM settings WHERE name='contacts'")[0][0])['city'] == 'Авторский город-once'

            # Старая физическая схема обновляется в staging, журнал текущего сайта сохраняется.
            existing_ids = {row[0] for row in sql('SELECT id FROM migration_log')}
            body = request('/admin/backups')[1]
            status, body, _ = request('/admin/backups', {'csrf': token(body), 'action': 'restore', 'confirm_restore': '1'}, old_copy)
            assert status == 200 and 'Вход в админку'.encode() in body, body.decode()[-1500:]
            assert version() == 12 and existing_ids.issubset({row[0] for row in sql('SELECT id FROM migration_log')})
            assert sql('SELECT status FROM migration_log WHERE id=?', (event['id'],))[0][0] == 'success', 'Do not replace finished live history with old started snapshot'
            body = login()
            body = request('/admin/backups')[1]
            future = temporary / 'future.sqlite'
            future.write_bytes((data / 'site.sqlite').read_bytes())
            with closing(sqlite3.connect(future)) as db, db:
                db.execute('INSERT INTO schema_version VALUES(13)')
            status, body, _ = request('/admin/backups', {'csrf': token(body), 'action': 'restore', 'confirm_restore': '1'}, future.read_bytes())
            assert status == 422 and 'более новой версией'.encode() in body and version() == 12
            # Ошибка staged-перехода не заменяет live-базу.
            migration(11, "throw new RuntimeException('Staging rejected');")
            before_rows = sql('SELECT * FROM records ORDER BY kind,id')
            status, body, _ = request('/admin/backups', {'csrf': token(body), 'action': 'restore', 'confirm_restore': '1'}, old_copy)
            assert status == 422 and b'Staging rejected' in body
            assert version() == 12 and sql('SELECT * FROM records ORDER BY kind,id') == before_rows
            assert request('/var/site.sqlite')[0] == 404
            assert request('/config/migrations-schema.sql')[0] == 404
            assert request('/admin/backups', {'csrf': token(body), 'action': 'download', 'filename': '../site.sqlite'})[0] == 422
            # Незавершённая попытка не запускается снова до явного повтора.
            migration(13, '')
            fingerprint = cli('-r', "require 'app/core/bootstrap.php'; echo migrationFingerprint();").stdout
            sql("UPDATE migration_state SET fingerprint=?,status='started',active_run='interrupted' WHERE id=1", (fingerprint,))
            before = len(history())
            assert request('/')[0] == 503 and len(history()) == before
            body = request('/admin/updates')[1]
            assert request('/admin/updates', {'csrf': token(body)})[0] == 200 and version() == 13
            # Пять снимков миграций не вытесняют ручные и предварительные копии восстановления.
            existing_other = {p.name for p in (data / 'backups').glob('*') if not p.name.startswith('before-migrate-')}
            result = cli('-r', "require 'app/core/bootstrap.php'; $lock=applicationLock(true); for($i=0;$i<7;$i++) createMigrationBackup(database(),13,14);")
            assert result.returncode == 0, result.stderr
            assert len(list((data / 'backups').glob('before-migrate-*.sqlite'))) == 5
            assert existing_other.issubset({p.name for p in (data / 'backups').glob('*')})
            # Блокировка имеет предел ожидания и возвращает 503, не 500 и не deadlock.
            holder = subprocess.Popen(['php', '-r', "require 'app/core/bootstrap.php'; $lock=applicationLock(true); echo 'locked'; fflush(STDOUT); usleep(6500000);"], cwd=source, env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
            try:
                assert holder.stdout.read(6) == b'locked'
                started = time.monotonic()
                assert request('/')[0] == 503 and time.monotonic() - started < 6.3
            finally:
                holder.terminate()
                holder.wait(timeout=10)
                holder.stdout.close()
                holder.stderr.close()
            assert request('/')[0] == 200
            # Реальная остановка процесса до COMMIT: hot journal откатывается, повтор блокируется.
            schema.write_text(schema.read_text(encoding='utf-8').replace("test_note TEXT DEFAULT ''\n", "test_note TEXT DEFAULT '',\n    interrupted TEXT\n"), encoding='utf-8')
            migration(14, "addMigrationColumn($pdo,'orders','interrupted','TEXT'); file_put_contents(appConfig('data_dir').'/entered','1'); if(!is_file(appConfig('data_dir').'/continue')) usleep(20000000);")
            worker = subprocess.Popen(['php', 'bin/migrate.php'], cwd=source, env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
            try:
                for attempt in range(100):
                    if (data / 'entered').exists():
                        break
                    time.sleep(.02)
                assert (data / 'entered').exists()
            finally:
                worker.terminate()
                worker.wait(timeout=10)
                worker.stdout.close()
                worker.stderr.close()
            before_mail = len(smtp_handler.messages)
            partial = data / 'backups/before-migrate-v13-to-v14-20000101-000000-00000000.sqlite.partial'
            partial.write_bytes(b'interrupted snapshot')
            assert request('/')[0] == 503 and version() == 13
            assert not partial.exists()
            assert not any(row[1] == 'interrupted' for row in sql('PRAGMA table_info(orders)'))
            assert history()[-1]['status'] == 'failed' and len(smtp_handler.messages) == before_mail + 1
            (data / 'continue').write_text('1')
            body = request('/admin/updates')[1]
            assert request('/admin/updates', {'csrf': token(body)})[0] == 200 and version() == 14
            # После COMMIT повтор не нужен, а неотправленное письмо подхватит следующий запрос.
            migration(15, '')
            worker = subprocess.Popen(['php', '-r', "require 'app/core/bootstrap.php'; $lock=applicationLock(true); $r=applyApplicationMigrations('cli',false,null,null,false); if(!$r['ok']) exit(1); echo 'committed'; fflush(STDOUT); usleep(20000000);"], cwd=source, env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
            try:
                assert worker.stdout.read(9) == b'committed'
            finally:
                worker.terminate()
                worker.wait(timeout=10)
                worker.stdout.close()
                worker.stderr.close()
            before = len(history())
            before_mail = len(smtp_handler.messages)
            assert version() == 15 and request('/')[0] == 200
            assert len(history()) == before and len(smtp_handler.messages) == before_mail + 1
            # Отказ SMTP не отменяет успешную миграцию.
            with socket.socket() as sock:
                sock.bind(('127.0.0.1', 0))
                closed_port = sock.getsockname()[1]
            mail.write_text(mail.read_text(encoding='utf-8').replace(str(smtp.server_address[1]), str(closed_port)), encoding='utf-8')
            migration(16, '')
            assert request('/')[0] == 200 and version() == 16
            assert sql("SELECT mail_status FROM migration_log WHERE entry_type='package' ORDER BY rowid DESC LIMIT 1")[0][0] == 'failed'
            # Нет возможности сохранить копию: изменений БД нет, повтор только вручную.
            migration(17, '')
            (data / 'backups').rename(data / 'backups-held')
            (data / 'backups').write_text('blocked path')
            try:
                assert request('/')[0] == 503 and version() == 16
            finally:
                (data / 'backups').unlink()
                (data / 'backups-held').rename(data / 'backups')
            before = len(history())
            assert request('/')[0] == 503 and len(history()) == before
            body = request('/admin/updates')[1]
            status, body, _ = request('/admin/updates', {'csrf': token(body)})
            assert status == 200 and version() == 17, (status, version(), re.findall(rb'<p[^>]*role="alert"[^>]*>(.*?)</p>', body), history()[-1].get('error'))
            # Недоступен сам SQL-журнал: пакет не начинается, аварийный маркер блокирует цикл.
            migration(18, '')
            sql("CREATE TRIGGER deny_journal BEFORE INSERT ON migration_log BEGIN SELECT RAISE(FAIL,'journal denied'); END")
            before = len(history())
            copies_before = len(list((data / 'backups').glob('before-migrate-*.sqlite')))
            assert request('/')[0] == 503 and version() == 17
            assert (data / 'migration-failure.json').exists()
            assert request('/')[0] == 503 and len(history()) == before
            assert len(list((data / 'backups').glob('before-migrate-*.sqlite'))) == copies_before
            sql('DROP TRIGGER deny_journal')
            body = request('/admin/updates')[1]
            assert b'journal denied' in body
            assert request('/admin/updates', {'csrf': token(body)})[0] == 200 and version() == 18
            assert not (data / 'migration-failure.json').exists()
            assert history()[-2]['status'] == 'failed' and 'journal denied' in history()[-2]['error'], 'Preserve the failed attempt after SQL journal is repaired'
            # Более новая live-база не изменяется старым кодом.
            sql('INSERT INTO schema_version VALUES(19)')
            before_rows = sql('SELECT * FROM migration_log ORDER BY id')
            assert request('/')[0] == 503
            assert sql('SELECT * FROM migration_log ORDER BY id') == before_rows and version() == 19
            assert 'База новее'.encode() in request('/admin/updates')[1]
            print('PASS: first public request, SQL facts/durations, SMTP success/error, ack/CSRF, safe mode, fingerprint/retry, concurrency, staging restore/history merge, future-copy rejection and live-data preservation')
        finally:
            server.terminate()
            server.wait(timeout=10)
            log.close()
            smtp.shutdown()
            thread.join()


if __name__ == '__main__':
    run()
