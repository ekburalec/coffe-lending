"""Проверка двух ZIP на локальном Apache/XAMPP: .htaccess и выдача фото через PHP."""
from pathlib import Path
import os
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request
import zipfile

ROOT = Path(__file__).resolve().parents[1]
package = Path(sys.argv[1]).resolve()
xampp = Path(sys.argv[2] if len(sys.argv) > 2 else 'C:/xampp')
with tempfile.TemporaryDirectory(prefix='hosting-apache-', dir=ROOT / 'var') as work:
    tree = Path(work)
    public = tree / 'public_html'
    for name in ['01-site.zip', '02-initial-data.zip']:
        with zipfile.ZipFile(package / name) as archive:
            assert all((public / entry).resolve().is_relative_to(public.resolve()) for entry in archive.namelist())
            archive.extractall(public)
    (public / 'data/probe.json').write_text('private-probe')
    (public / 'data/mail.php').write_text("<?php return ['enabled'=>false];")
    image = 'a' * 32 + '.webp'
    (public / 'uploads' / image).write_bytes(b'photo-probe')
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    def path(value):
        return Path(value).resolve().as_posix()
    configuration = [
        f'ServerRoot "{path(xampp / "apache")}"',
        f'Listen 127.0.0.1:{port}',
        'ServerName localhost',
        f'PidFile "{path(tree / "httpd.pid")}"',
        f'ErrorLog "{path(tree / "apache-error.log")}"',
    ]
    for name in ['authz_core', 'authz_host', 'dir', 'mime', 'headers', 'rewrite', 'env']:
        configuration.append(f'LoadModule {name}_module modules/mod_{name}.so')
    for name in ['php8ts.dll', 'libpq.dll', 'libsqlite3.dll']:
        configuration.append(f'LoadFile "{path(xampp / "php" / name)}"')
    configuration += [
        f'LoadModule php_module "{path(xampp / "php/php8apache2_4.dll")}"',
        f'PHPINIDir "{path(tree)}"',
        'TypesConfig conf/mime.types',
        '<FilesMatch "\\.php$">', 'SetHandler application/x-httpd-php', '</FilesMatch>',
        f'DocumentRoot "{path(public)}"',
        f'<Directory "{path(public)}">', 'AllowOverride All', 'Require all granted', '</Directory>',
        'SetEnv APP_MIGRATION_MAIL 0',
    ]
    (tree / 'httpd.conf').write_text('\n'.join(configuration), encoding='utf-8')
    (tree / 'php.ini').write_text(f'extension_dir="{path(xampp / "php/ext")}"\n' + '\n'.join('extension=' + name for name in ['pdo_sqlite', 'sqlite3', 'mbstring', 'fileinfo', 'gd', 'zip', 'openssl']) + '\ndisplay_errors=Off\nlog_errors=On\n', encoding='utf-8')
    env = dict(os.environ)
    for key in ['APP_DATA_DIR', 'APP_UPLOAD_DIR', 'APP_MAIL_CONFIG']:
        env.pop(key, None)
    log = open(tree / 'process.log', 'w')
    process = subprocess.Popen([str(xampp / 'apache/bin/httpd.exe'), '-f', str(tree / 'httpd.conf')], env=env, stdout=log, stderr=log, creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
    def request(url):
        try:
            response = urllib.request.urlopen(f'http://127.0.0.1:{port}' + url, timeout=10)
        except urllib.error.HTTPError as error:
            response = error
        return response.status, response.read()
    try:
        for attempt in range(80):
            try:
                result = request('/hosting-check.php')
                break
            except urllib.error.URLError:
                if process.poll() is not None:
                    raise AssertionError((tree / 'process.log').read_text())
                time.sleep(.1)
        else:
            raise AssertionError('Apache did not start')
        assert result[0] == 200 and 'не выполнено'.encode() not in result[1], result
        assert request('/')[0] == 200
        for url in ['/config/admin.php', '/data/site.sqlite', '/data/probe.json', '/data/mail.php', '/uploads/' + image, '/01-site.zip']:
            assert request(url)[0] == 403, url
        assert request('/assets/img/uploads/' + image) == (200, b'photo-probe')
        # Локальные .htaccess продолжают защищать данные без корневого правила rewrite.
        htaccess = public / '.htaccess'
        htaccess.write_text(htaccess.read_text(encoding='utf-8').replace('|data|uploads|', '|'), encoding='utf-8')
        assert request('/data/probe.json')[0] == 403
        assert request('/uploads/' + image)[0] == 403
        print('PASS: Apache health/homepage, protected config/database/mail/JSON/uploads/ZIP, PHP media route, independent directory protections')
    finally:
        subprocess.run([str(xampp / 'apache/bin/httpd.exe'), '-f', str(tree / 'httpd.conf'), '-k', 'shutdown'], capture_output=True)
        try:
            process.wait(timeout=10)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait(timeout=5)
        log.close()
