"""Изолированные HTTP-проверки. Рабочая БД и фотографии не изменяются."""
import http.cookiejar
import os
from pathlib import Path
import re
import secrets
import sqlite3
import json
import io
import zipfile
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(os.environ.get("COFFEE_TEST_ROOT", str(Path(__file__).resolve().parents[1]))).resolve()


def run():
    with tempfile.TemporaryDirectory(prefix="coffee-test-") as directory:
        env = dict(os.environ, APP_DATA_DIR=directory, APP_UPLOAD_DIR=str(Path(directory) / "uploads"), APP_PASSWORD_HIBP='0')
        subprocess.run(["php", "bin/migrate.php"], cwd=ROOT, env=env, check=True, capture_output=True)
        password = secrets.token_urlsafe(54)  # 72 ASCII bytes, legacy bcrypt boundary.
        algorithms = json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(password_algos());'], text=True))
        subprocess.run(["php", "bin/create-admin.php", "testadmin"], input=password, text=True, cwd=ROOT, env=env, check=True, capture_output=True)
        # Проверить вход с прежним bcrypt-хешем и явный переход на новый алгоритм при смене.
        legacy_hash = subprocess.run(['php', '-r', 'echo password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT);'], input=password, text=True, check=True, capture_output=True).stdout
        with sqlite3.connect(str(Path(directory) / 'site.sqlite')) as legacy_db:
            initial_hash = legacy_db.execute('SELECT password_hash FROM admins WHERE id=1').fetchone()[0]
            for invalid in ['short', 'я' * 7, 'passwordpassword', 'a' * 129, 'a' * 15 + '\0']:
                rejected = subprocess.run(['php', 'bin/create-admin.php', 'testadmin', '--reset'], input=invalid, text=True, cwd=ROOT, env=env, capture_output=True)
                assert rejected.returncode == 1, 'CLI must share the new password policy'
                assert legacy_db.execute('SELECT password_hash FROM admins WHERE id=1').fetchone()[0] == initial_hash
            legacy_db.execute('UPDATE admins SET password_hash=? WHERE id=1', (legacy_hash,))
        legacy_db.close()
        modules = subprocess.check_output(["php", "-m"], text=True).lower().splitlines()
        extension_flags = [flag for name in ["gd", "zip"] if name not in modules for flag in ["-d", "extension=" + name]]
        process = subprocess.Popen(["php"] + extension_flags + [ "-d", "display_errors=0", "-d", "upload_tmp_dir=" + directory, "-S", "localhost:8093", "router.php"], cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=open(Path(directory) / "server.log", "w"))
        jar = http.cookiejar.CookieJar()
        client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))

        def request(path, data=None, files=None, raw=False, opener=None):
            body = urllib.parse.urlencode(data).encode() if data is not None else None
            headers = {}
            if files:
                boundary = "coffee-" + secrets.token_hex(12)
                chunks = []
                for name, value in (data or {}).items():
                    chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode())
                for name, (filename, mime, content) in files.items():
                    chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"; filename="{filename}"\r\nContent-Type: {mime}\r\n\r\n'.encode() + content + b"\r\n")
                chunks.append(f"--{boundary}--\r\n".encode())
                body = b"".join(chunks)
                headers["Content-Type"] = "multipart/form-data; boundary=" + boundary
            req = urllib.request.Request("http://localhost:8093" + path, body, headers)
            try:
                response = (opener or client).open(req, timeout=5)
            except urllib.error.HTTPError as error:
                response = error
            content = response.read()
            return response.status, content if raw else content.decode(), response.headers

        def token(html):
            return re.search(r'name="csrf" value="([a-f0-9]+)"', html).group(1)

        try:
            for attempt in range(40):
                try:
                    status, html, headers = request("/admin")
                    break
                except urllib.error.URLError:
                    time.sleep(.1)
            assert status == 200 and "Вход в админку" in html
            assert 'Вход в админку' in request('/admin/password')[1]
            assert 'Вход в админку' in request('/admin/password', {'csrf': 'bad', 'new_password': 'invalid'})[1]
            assert request("/admin/records/reorder", {"csrf": "bad"})[0] == 401
            csrf = token(html)
            assert request("/admin/login", {"csrf": "wrong", "username": "testadmin", "password": password})[0] == 403
            status, html, _ = request("/admin/login", {"csrf": csrf, "username": "testadmin", "password": password})
            assert status == 200 and 'Панель управления' in html
            assert token(html) != csrf, "CSRF rotates after login"
            assert request("/config/seed.json")[0] == 404
            assert request("/var/site.sqlite")[0] == 404
            assert request("/app/core/bootstrap.php")[0] == 404
            assert request('/admin/records/reorder', {'csrf': 'bad'})[0] == 403
            csrf = token(html)
            db = sqlite3.connect(str(Path(directory) / "site.sqlite"))
            assert db.execute("SELECT count(*) FROM records WHERE kind='products'").fetchone()[0] == 12
            assert db.execute('SELECT MAX(version) FROM schema_version').fetchone()[0] == 9
            password_page = request('/admin/password')[1]
            assert '<h1 class="admin__title">Пароль</h1>' in password_page and 'autocomplete="new-password"' in password_page
            assert '<strong>testadmin</strong>' in password_page and 'php bin/create-admin.php НОВЫЙ_ЛОГИН --reset' in password_page
            assert 'Cache-Control' in request('/admin/password')[2]
            old_hash = db.execute('SELECT password_hash FROM admins WHERE id=1').fetchone()[0]
            peer = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
            peer_csrf = token(request('/admin/login', opener=peer)[1])
            assert 'Панель управления' in request('/admin/login', {'csrf': peer_csrf, 'username': 'testadmin', 'password': password}, opener=peer)[1]
            # Новый Argon2id-пароль может иметь тот же 72-байтовый префикс, что и прежний bcrypt.
            new_password = password + ' я ' if 'argon2id' in algorithms else ' ' + 'я' * 35 + ' '
            change = dict(csrf=token(password_page), current_password=password, new_password=new_password, confirm_password=new_password)
            assert request('/admin/password', dict(change, csrf='bad'))[0] == 403
            assert request('/admin/password', dict(change, current_password='incorrect'))[0] == 422
            assert request('/admin/password', dict(change, confirm_password='different'))[0] == 422
            for invalid_password in ['short', 'я' * 7, 'a' * 129, 'я' * 129, 'a' * 15 + '\0', 'passwordpassword', password]:
                assert request('/admin/password', dict(change, new_password=invalid_password, confirm_password=invalid_password))[0] == 422
            assert request('/admin/password', dict(change, new_password=['invalid']))[0] == 422
            assert db.execute('SELECT password_hash FROM admins WHERE id=1').fetchone()[0] == old_hash
            old_session = next(cookie.value for cookie in jar if cookie.name == 'coffee_admin')
            changed_status, changed_page, _ = request('/admin/password', change)
            assert changed_status == 200 and 'Пароль изменён.' in changed_page
            assert new_password not in changed_page and 'value="' + password + '"' not in changed_page
            assert token(changed_page) != change['csrf']
            assert next(cookie.value for cookie in jar if cookie.name == 'coffee_admin') != old_session
            assert db.execute('SELECT password_hash FROM admins WHERE id=1').fetchone()[0] != old_hash
            assert 'Вход в админку' in request('/admin/password', opener=peer)[1], 'Other sessions must expire'
            assert 'data-visual-editor' not in request('/', opener=peer)[1], 'Revoked sessions must lose the site editor'
            assert 'Панель управления' in request('/admin')[1], 'Current session must survive'
            login_after_change = request('/admin/logout', {'csrf': token(changed_page)})[1]
            login_csrf = token(login_after_change)
            assert request('/admin/login', {'csrf': login_csrf, 'username': 'testadmin', 'password': password})[0] == 422
            assert request('/admin/login', {'csrf': login_csrf, 'username': 'testadmin', 'password': new_password.strip()})[0] == 422
            assert request('/admin/login', {'csrf': login_csrf, 'username': 'testadmin', 'password': new_password + 'x'})[0] == 422
            assert 'Панель управления' in request('/admin/login', {'csrf': login_csrf, 'username': 'testadmin', 'password': new_password})[1]
            csrf_changed = token(request('/admin/password')[1])
            assert request('/admin/password', dict(csrf=csrf_changed, current_password=new_password, new_password=password, confirm_password=password))[0] == 200
            if 'argon2id' in algorithms:
                full_length = '😀' * 128  # 128 code points, 512 bytes, 256 UTF-16 units.
                long_form = dict(csrf=token(request('/admin/password')[1]), current_password=password, new_password=full_length, confirm_password=full_length)
                assert request('/admin/password', long_form)[0] == 200
                assert db.execute('SELECT password_hash FROM admins WHERE id=1').fetchone()[0].startswith('$argon2id$')
                check_long = dict(csrf=token(request('/admin/password')[1]), current_password=full_length + 'x', new_password=password, confirm_password=password)
                assert request('/admin/password', check_long)[0] == 422
                assert request('/admin/password', dict(check_long, current_password=full_length))[0] == 200
            csrf = token(request('/admin/password')[1])
            # Пять неверных текущих паролей ограничивают только смену пароля.
            for attempt in range(5):
                assert request('/admin/password', dict(change, csrf=csrf, current_password='incorrect'))[0] == 422
            assert request('/admin/password', dict(change, csrf=csrf))[0] == 429
            assert 'Панель управления' in request('/admin')[1]
            db.execute('DELETE FROM login_attempts')
            db.commit()
            assert 'href="#reviews"' in request('/')[1]
            assert 'Отзывов пока нет.' in request('/')[1]
            assert 'Автокопий пока нет' in request('/admin/backups')[1]
            assert request('/')[1].count('data-social-placeholder') == 5
            social_editor = request('/admin/edit?section=social')[1]
            assert 'Соцсети' in social_editor and 'Сохранить соцсети' in social_editor
            assert 'name="vk_url"' not in request('/admin/edit?section=contacts')[1]
            legacy_contacts = json.loads(db.execute("SELECT payload FROM settings WHERE name='contacts'").fetchone()[0])
            legacy_contacts['vk_url'] = 'https://example.com/legacy'
            db.execute("UPDATE settings SET payload=? WHERE name='contacts'", (json.dumps(legacy_contacts),))
            db.commit()
            assert 'href="https://example.com/legacy"' in request('/')[1]
            # Старая БД без settings.social остаётся допустимой резервной копией.
            subprocess.run(['php', '-r', 'require "app/core/bootstrap.php"; $p=appConfig("data_dir")."/legacy.sqlite"; databaseSnapshot($p); validateBackupDatabase($p,[]);'], cwd=ROOT, env=env, check=True, capture_output=True)
            social = dict(re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"', request('/admin/edit?section=social')[1]))
            assert social['vk_url'] == 'https://example.com/legacy'
            social['vk_name'] = 'Клуб <кофе>'
            social['vk_label'] = 'CF'
            social['vk_url'] = 'https://example.com/community'
            assert request('/admin/edit?section=social', dict(social, csrf='bad'))[0] == 403
            assert request('/admin/edit?section=social', dict(social, vk_url='javascript:alert(1)'))[0] == 422
            assert request('/admin/edit?section=social', dict(social, vk_name=''))[0] == 422
            assert request('/admin/edit?section=social', dict(social, vk_label='ВК'))[0] == 422
            assert request('/admin/edit?section=social', dict(social, vk_label='ABC'))[0] == 422
            assert request('/admin/edit?section=social', social)[0] == 200
            social_html = request('/')[1]
            assert re.search(r'href="https://example.com/community"\s+target="_blank" rel="noopener noreferrer"', social_html)
            assert 'title="Клуб &lt;кофе&gt;"' in social_html and '#social-vk' in social_html
            assert social_html.count('data-social-placeholder') == 4
            hidden_social = dict(social)
            hidden_social.pop('vk_visible')
            assert request('/admin/edit?section=social', hidden_social)[0] == 200
            hidden_html = request('/')[1]
            assert 'https://example.com/community' not in hidden_html and '>CF</span>' not in hidden_html
            saved_social = json.loads(db.execute("SELECT payload FROM settings WHERE name='social'").fetchone()[0])
            assert saved_social['vk_visible'] == 0 and saved_social['vk_url'] == social['vk_url']
            assert request('/admin/edit?section=social', social)[0] == 200
            assert 'href="https://example.com/community"' in request('/')[1]
            only_vk = {key: value for key, value in social.items() if not key.endswith('_visible') or key == 'vk_visible'}
            assert request('/admin/edit?section=social', only_vk)[0] == 200
            only_vk_html = request('/')[1]
            assert 'data-social-placeholder' not in only_vk_html and 'site-footer__social-note' not in only_vk_html
            only_vk.pop('vk_visible')
            assert request('/admin/edit?section=social', only_vk)[0] == 200
            assert 'Мы в соцсетях' not in request('/')[1]
            # Старые настройки и копии без visible сохраняют показ всех сетей.
            old_social = {key: value for key, value in social.items() if not key.endswith('_visible') and key != 'csrf'}
            db.execute("UPDATE settings SET payload=? WHERE name='social'", (json.dumps(old_social),))
            db.commit()
            assert request('/')[1].count('site-footer__social-link') == 5
            subprocess.run(['php', '-r', 'require "app/core/bootstrap.php"; $p=appConfig("data_dir")."/old-social.sqlite"; databaseSnapshot($p); validateBackupDatabase($p,[]);'], cwd=ROOT, env=env, check=True, capture_output=True)
            assert request('/admin/edit?section=social', social)[0] == 200
            legacy_contacts['csrf'] = csrf
            assert request('/admin/edit?section=contacts', legacy_contacts)[0] == 200
            assert 'href="https://example.com/community"' in request('/')[1]
            social['vk_url'] = ''
            assert request('/admin/edit?section=social', social)[0] == 200
            assert request('/')[1].count('data-social-placeholder') == 5
            for section, label_field in [('navigation', 'name'), ('faq', 'question')]:
                editor = request('/admin/edit?section=' + section)[1]
                assert 'data-reorder-section="' + section + '"' in editor and 'data-reorder-handle' in editor
                before = db.execute('SELECT id,payload,visible FROM records WHERE kind=? ORDER BY sort_order,id', (section,)).fetchall()
                ids = [r[0] for r in before]
                version = re.search(r'data-reorder-version="([a-f0-9]+)"', editor)[1]
                move = dict(csrf=csrf, section=section, ids=json.dumps(list(reversed(ids))), version=version)
                assert request('/admin/records/reorder', dict(move, section='settings'))[0] == 422
                assert request('/admin/records/reorder', dict(move, ids=json.dumps(ids[:-1])))[0] == 422
                assert request('/admin/records/reorder', dict(move, ids=json.dumps([ids[0]] * len(ids))))[0] == 422
                status, response, _ = request('/admin/records/reorder', move)
                assert status == 200
                assert db.execute('SELECT id FROM records WHERE kind=? ORDER BY sort_order,id', (section,)).fetchall() == [(id,) for id in reversed(ids)]
                assert request('/admin/records/reorder', move)[0] == 409
                assert sorted(db.execute('SELECT id,payload,visible FROM records WHERE kind=?', (section,)).fetchall()) == sorted(before)
                public = request('/')[1]
                labels = [json.loads(r[1])[label_field] for r in reversed(before)]
                assert public.index(labels[0]) < public.index(labels[1])
                assert request('/admin/records/reorder', dict(move, ids=json.dumps(ids), version=json.loads(response)['version']))[0] == 200
            status, html, _ = request("/admin/edit?section=categories&new=1", {"csrf": csrf, "name": "Тест", "sort_order": 4, "visible": 1})
            assert status == 200 and "Изменения сохранены" in html
            editor = request("/admin/edit?section=products")[1]
            assert 'data-reorder-list' in editor and 'Выше</button>' not in editor and 'Ниже</button>' not in editor
            version = re.search(r'data-reorder-category="coffee" data-reorder-version="([a-f0-9]+)"', editor).group(1)
            coffee = [r[0] for r in db.execute("SELECT id FROM records WHERE kind='products' AND json_extract(payload,'$.category')='coffee' ORDER BY sort_order,id")]
            ordered = list(reversed(coffee))
            move = {"csrf": csrf, "category": "coffee", "version": version, "ids": json.dumps(ordered)}
            assert request("/admin/products/reorder", dict(move, csrf="bad"))[0] == 403
            assert request("/admin/products/reorder", dict(move, ids=json.dumps([coffee[0]] * len(coffee))))[0] == 422
            assert request("/admin/products/reorder", dict(move, ids=json.dumps(["black-tea"] + ordered[1:])))[0] == 422
            status, result, _ = request("/admin/products/reorder", move)
            assert status == 200, result
            assert [r[0] for r in db.execute("SELECT id FROM records WHERE kind='products' AND json_extract(payload,'$.category')='coffee' ORDER BY sort_order,id")] == ordered
            landing_order = re.findall(r'data-product="([^"]+)"', request("/")[1])[:len(coffee)]
            assert landing_order == ordered
            assert request("/admin/products/reorder", move)[0] == 409
            assert [r[0] for r in db.execute("SELECT id FROM records WHERE kind='products' AND json_extract(payload,'$.category')='coffee' ORDER BY sort_order,id")] == ordered
            category_id = db.execute("SELECT id FROM records WHERE kind='categories' AND json_extract(payload, '$.name')='Тест'").fetchone()[0]
            product = {"csrf": csrf, "name": "Новый напиток", "category": category_id, "description": "Вкус", "ingredients": "Вода", "portion": "200 мл", "price": 125, "available": 1, "visible": 1, "sort_order": 1, "alt": "Чашка", "image": ""}
            file = (ROOT / "assets/img/menu/photo_2.webp").read_bytes()
            status, html, _ = request("/admin/edit?section=products&new=1", product, {"image_upload": ("drink.webp", "image/webp", file)})
            assert status == 200 and "Изменения сохранены" in html, html[:200]
            product_id, payload = db.execute("SELECT id,payload FROM records WHERE kind='products' AND json_extract(payload, '$.name')='Новый напиток'").fetchone()
            image = json.loads(payload)["image"]
            assert (Path(directory) / "uploads" / Path(image).name).is_file()
            assert (Path(directory) / "uploads" / Path(image).name.replace(".webp", "@2x.webp")).is_file()
            product["image"] = image
            product["price"] = -1
            assert request("/admin/edit?section=products&id=" + product_id, product)[0] == 422
            assert request("/admin/edit?section=categories&id=" + category_id, {"csrf": csrf, "action": "delete", "confirm_delete": 1})[0] == 422
            product["price"] = 125
            assert request("/admin/edit?section=products&new=1", product, {"image_upload": ("bad.svg", "image/svg+xml", b"<svg/>")})[0] == 422
            contacts = {"csrf": csrf, "name": "Тест кофейня", "city": "Екатеринбург", "street": "Новый адрес", "phone": "+70000000000", "map_url": "javascript:alert(1)"}
            assert request("/admin/edit?section=contacts", contacts)[0] == 422
            contacts["map_url"] = "https://example.com/map"
            assert request("/admin/edit?section=contacts", contacts)[0] == 200
            assert request("/admin/edit?section=hours&id=1", {"csrf": csrf, "opens": "22:00", "closes": "08:00"})[0] == 422
            assert request("/admin/edit?section=hours&id=1", {"csrf": csrf, "opens": "08:00", "closes": "00:00"})[0] == 200
            special = {"csrf": csrf, "date": "2026-12-31", "closed": 1, "note": "Праздник", "visible": 1, "sort_order": 0}
            assert request("/admin/edit?section=exceptions&new=1", special)[0] == 200
            assert request("/admin/edit?section=exceptions&new=1", special)[0] == 422
            delivery = {"csrf": csrf, "fee": 200, "threshold": 1200, "zone": "Рядом", "pickup_time": "20 минут", "delivery_time": "50 минут"}
            assert request("/admin/edit?section=delivery", delivery)[0] == 422
            delivery["delivery_enabled"] = 1
            assert request("/admin/edit?section=delivery", delivery)[0] == 200
            delivery["threshold"] = "12.5"
            assert request("/admin/edit?section=delivery", delivery)[0] == 422
            for section in ["navigation", "content", "images", "faq", "announcements", "reviews", "rating"]:
                assert request("/admin/edit?section=" + section)[0] == 200, section
            announcement = {"csrf": csrf, "text": "Праздничный график", "starts": "2026-12-31T08:00", "ends": "2026-12-31T20:00", "sort_order": 0, "visible": 1}
            assert request("/admin/edit?section=announcements&new=1", announcement)[0] == 200
            announcement["ends"] = "2026-12-30T20:00"
            assert request("/admin/edit?section=announcements&new=1", announcement)[0] == 422
            assert request("/admin/edit?section=rating", {"csrf": csrf, "value": "4.9", "count": 100, "source": ""})[0] == 422
            assert request("/admin/edit?section=navigation&new=1", {"csrf": csrf, "name": "Плохой пункт", "target": "#missing"})[0] == 422
            status, landing, _ = request("/")
            assert status == 200
            assert "Новый напиток" in landing and "Новый адрес" in landing and "Тест кофейня" in landing
            assert 'data-delivery-fee="200"' in landing and 'data-free-delivery-from="1200"' in landing
            assert 'value="pickup"' not in landing and 'value="delivery" checked' in landing
            assert landing.count('data-product=') == 13 and landing.count('data-order-row=') == 13
            code = "require 'app/core/bootstrap.php'; echo json_encode([openingHours(new DateTimeImmutable('2026-12-31T10:00:00+05:00')), count(activeAnnouncements(new DateTimeImmutable('2026-12-31T08:00:00+05:00'))), count(activeAnnouncements(new DateTimeImmutable('2026-12-31T20:00:00+05:00'))), count(activeAnnouncements(new DateTimeImmutable('2026-12-31T20:01:00+05:00')))]);"
            result = subprocess.run(["php", "-r", code], cwd=ROOT, env=env, check=True, capture_output=True)
            hours, begin, end, after = json.loads(result.stdout)
            assert hours["special"] and "закрыто" in hours["today"]
            assert [begin, end, after] == [1, 1, 0]
            product["price"] = 125
            product.pop("available")
            assert request("/admin/edit?section=products&id=" + product_id, product)[0] == 200
            landing = request("/")[1]
            assert landing.count('data-product=') == 13 and landing.count('data-order-row=') == 12 and "Нет в наличии" in landing
            assert request("/admin/edit?section=navigation&new=1", {"csrf": csrf, "name": "Помощь", "target": "#faq", "sort_order": 9, "visible": 1})[0] == 200
            assert request("/admin/edit?section=content&id=copy-1", {"csrf": csrf, "text": "Тестовый заголовок <script>bad</script>"})[0] == 200
            assert request("/admin/edit?section=faq&new=1", {"csrf": csrf, "question": "Тестовый вопрос", "mode": "manual", "prefix": "", "answer": "Тестовый ответ", "sort_order": 10, "visible": 1})[0] == 200
            assert request("/admin/edit?section=reviews&new=1", {"csrf": csrf, "name": "Автор теста", "text": "Тестовый отзыв", "source": "https://example.com/review", "sort_order": 0, "visible": 1})[0] == 200
            assert request("/admin/edit?section=rating", {"csrf": csrf, "value": "4.9", "count": 10, "source": "https://example.com/rating"})[0] == 200
            assert request("/admin/edit?section=announcements&new=1", {"csrf": csrf, "text": "Объявление без дат", "starts": "", "ends": "", "sort_order": 0, "visible": 1})[0] == 200
            landing = request("/")[1]
            for value in ["Помощь", "Тестовый заголовок", "Тестовый вопрос", "Тестовый ответ", "Тестовый отзыв", "4.9", "Объявление без дат"]:
                assert value in landing, value
            assert '<script>bad</script>' not in landing
            assert 'data-reviews-track' in landing and landing.index('id="reviews"') < landing.index('id="faq"')
            review_id = db.execute("SELECT id FROM records WHERE kind='reviews'").fetchone()[0]
            review_url = "/admin/edit?section=reviews&id=" + review_id
            assert request(review_url, {"csrf": "bad", "action": "toggle_visibility"})[0] == 403
            assert request("/admin/edit?section=navigation&new=1", {"csrf": csrf, "name": "Отзывы", "target": "#reviews", "sort_order": 10, "visible": 1})[0] == 200
            assert 'href="#reviews"' in request("/")[1]
            status, review_editor, _ = request(review_url, {"csrf": csrf, "action": "toggle_visibility"})
            assert status == 200 and "Скрыто" in review_editor and "Показать" in review_editor
            empty_reviews = request("/")[1]
            assert 'id="reviews"' in empty_reviews and 'href="#reviews"' in empty_reviews and 'Отзывов пока нет.' in empty_reviews
            assert request(review_url, {"csrf": csrf, "action": "toggle_visibility"})[0] == 200
            assert 'id="reviews"' in request("/")[1]
            assert request(review_url, {"csrf": csrf, "action": "delete"})[0] == 422
            assert request(review_url, {"csrf": csrf, "action": "delete", "confirm_delete": 1})[0] == 200
            inline_review = {"csrf": csrf, "return_to": "list", "name": "Автор теста", "text": "Тестовый отзыв", "source": "https://example.com/review", "sort_order": 0, "visible": 1}
            status, inline_html, _ = request("/admin/edit?section=reviews", inline_review)
            assert status == 200 and 'id="add-record"' in inline_html and 'id="rating-title"' in inline_html
            assert 'id="rating-source"' in inline_html and 'id="field-source"' in inline_html
            assert request('/admin/edit?section=reviews', dict(inline_review, source=''))[0] == 422
            assert request('/admin/edit?section=reviews', dict(inline_review, image='assets/img/placeholders/avatar.webp', alt=''))[0] == 422
            # Демо-импорт запускается явно, повторный вызов сохраняет правки.
            subprocess.run(['php', 'bin/seed-demo-reviews.php'], cwd=ROOT, env=env, check=True, capture_output=True)
            demo_count = db.execute("SELECT count(*) FROM records WHERE kind='reviews'").fetchone()[0]
            demo_url = '/admin/edit?section=reviews&id=demo-review-anna'
            demo_record = json.loads(db.execute("SELECT payload FROM records WHERE id='demo-review-anna'").fetchone()[0])
            demo_record.update(csrf=csrf, text='Изменённый демо-текст', sort_order=2, visible=1)
            assert request(demo_url, demo_record)[0] == 200
            subprocess.run(['php', 'bin/seed-demo-reviews.php'], cwd=ROOT, env=env, check=True, capture_output=True)
            assert db.execute("SELECT count(*) FROM records WHERE kind='reviews'").fetchone()[0] == demo_count
            demo_landing = request('/')[1]
            assert 'Изменённый демо-текст' in demo_landing
            assert demo_landing.count('Демо-отзыв. Текст и автор вымышлены; изображения созданы для примера.') == 3
            assert 'placeholders/avatar@2x.webp 2x' in demo_landing
            assert request('/assets/img/placeholders/avatar@2x.webp', raw=True)[0] == 200
            assert request(demo_url, dict(demo_record, is_demo=0, source=''))[0] == 422
            # Загрузка из нижней формы работает без потери статуса демо.
            status, html, _ = request('/admin/edit?section=reviews', dict(inline_review, source='', is_demo=1, alt='Тестовая фотография'), {'image_upload': ('avatar.webp', 'image/webp', file)})
            assert status == 200 and 'id="add-record"' in html
            assert db.execute("SELECT count(*) FROM records WHERE kind='reviews' AND json_extract(payload,'$.alt')='Тестовая фотография'").fetchone()[0] == 1
            new_faq_id = db.execute("SELECT id FROM records WHERE kind='faq' AND json_extract(payload,'$.question')='Тестовый вопрос'").fetchone()[0]
            assert request("/admin/edit?section=faq&id=" + new_faq_id, {"csrf": csrf, "action": "toggle_visibility"})[0] == 200
            assert "Тестовый вопрос" not in request("/")[1]
            assert 'id="add-record"' in request("/admin/edit?section=faq")[1]
            visible_faq_ids = [r[0] for r in db.execute("SELECT id FROM records WHERE kind='faq' AND visible=1")]
            for faq_id in visible_faq_ids:
                assert request("/admin/edit?section=faq&id=" + faq_id, {"csrf": csrf, "action": "toggle_visibility"})[0] == 200
            no_faq = request("/")[1]
            assert 'id="faq"' not in no_faq and 'href="#faq"' not in no_faq
            for faq_id in visible_faq_ids:
                assert request("/admin/edit?section=faq&id=" + faq_id, {"csrf": csrf, "action": "toggle_visibility"})[0] == 200
            assert request("/admin/edit?section=categories&id=coffee", {"csrf": csrf, "name": "Кофе", "sort_order": 0})[0] == 200
            assert 'data-product="americano"' not in request("/")[1]
            assert request("/admin/edit?section=categories&id=coffee", {"csrf": csrf, "name": "Кофе", "sort_order": 0, "visible": 1})[0] == 200
            seo = {"csrf": csrf, "title": "Новое название", "description": "Описание <script>alert(1)</script>", "og_title": "Превью", "og_description": "Описание превью", "image": "assets/img/og-image.jpg"}
            assert request("/admin/edit?section=seo", seo)[0] == 200
            landing = request("/")[1]
            assert "<title>Новое название</title>" in landing
            assert '<script>alert(1)</script>' not in landing
            graph = json.loads(re.search(r'<script type="application/ld\+json">(.*?)</script>', landing, re.S).group(1))["@graph"]
            assert graph[0]["address"]["streetAddress"] == "Новый адрес"
            assert next(item for section in graph[0]["hasMenu"]["hasMenuSection"] for item in section["hasMenuItem"] if item["name"] == product["name"])["offers"]["price"] == 125
            faq_schema = [x["acceptedAnswer"]["text"] for x in graph[1]["mainEntity"]]
            assert any("200" in text and "1 200" in text for text in faq_schema)
            text_fields = {"csrf": csrf, "section_part": "texts", "title": "Новое название", "description": "Описание для поиска", "og_title": "Превью", "og_description": "Описание превью", "schema_description": "Отдельное описание schema.org"}
            old_image = json.loads(db.execute("SELECT payload FROM settings WHERE name='seo'").fetchone()[0])["image"]
            assert request("/admin/edit?section=seo", text_fields)[0] == 200
            seo_settings = json.loads(db.execute("SELECT payload FROM settings WHERE name='seo'").fetchone()[0])
            assert seo_settings["image"] == old_image
            preview_fields = {"csrf": csrf, "section_part": "preview", "image": old_image, "image_alt": "Кофе и десерт на превью"}
            assert request("/admin/edit?section=seo", preview_fields, {"image_upload": ("small.webp", "image/webp", file)})[0] == 422
            og_bytes = (ROOT / "assets/img/og-image.jpg").read_bytes()
            assert request("/admin/edit?section=seo", preview_fields, {"image_upload": ("preview.jpg", "image/jpeg", og_bytes)})[0] == 200
            seo_settings = json.loads(db.execute("SELECT payload FROM settings WHERE name='seo'").fetchone()[0])
            assert seo_settings["title"] == "Новое название" and seo_settings["schema_description"] == "Отдельное описание schema.org"
            assert seo_settings["image"] != old_image and seo_settings["image_alt"] == "Кофе и десерт на превью"
            for suffix in [".jpg", ".webp", "@2x.webp"]:
                assert (Path(directory) / "uploads" / (Path(seo_settings["image"]).stem + suffix)).is_file()
            seo_html = request("/admin/edit?section=seo")[1]
            assert 'id="seo-texts"' in seo_html and 'id="seo-preview"' in seo_html and 'data-character-count' in seo_html
            landing = request("/")[1]
            assert 'property="og:image:alt" content="Кофе и десерт на превью"' in landing
            graph = json.loads(re.search(r'<script type="application/ld\+json">(.*?)</script>', landing, re.S).group(1))["@graph"]
            assert graph[0]["description"] == "Отдельное описание schema.org"
            assert request("/" + image, raw=True)[1].startswith(b"RIFF")
            assert "Новый адрес" in request("/llms-full.txt")[1]
            assert json.loads(request("/manifest.webmanifest")[1])["name"] == "Тест кофейня"
            db.execute("DELETE FROM records WHERE kind='content' AND id='faq-title'")
            # Фиксированные поля дополняет версия 8, а не любой повторный запуск CLI.
            db.execute('DELETE FROM schema_version WHERE version>=8')
            db.commit()
            subprocess.run(["php", "bin/migrate.php"], cwd=ROOT, env=env, check=True, capture_output=True)
            assert db.execute("SELECT count(*) FROM records WHERE kind='content' AND id='faq-title'").fetchone()[0] == 1
            assert "Новое название" in request("/")[1]
            assert "Disallow: /" in request("/robots.txt")[1]
            assert request("/sitemap.xml")[0] == 404
            assert request("/admin/edit?section=hours&id=1", {"csrf": csrf, "opens": "09:00", "closes": "21:00"})[0] == 200
            landing = request("/")[1]
            footer = landing[landing.index('<footer'):]
            assert "09:00–21:00" in footer
            db.close()
            status, sqlite_bytes, headers = request("/admin/backups", {"csrf": csrf, "action": "export-db"}, raw=True)
            assert status == 200 and sqlite_bytes.startswith(b"SQLite format 3")
            assert request("/admin/backups", {"csrf": csrf, "action": "restore", "confirm_restore": 1}, {"backup": ("bad.sqlite", "application/octet-stream", b"invalid database")})[0] == 422
            status, archive, headers = request("/admin/backups", {"csrf": csrf, "action": "export-full"}, raw=True)
            assert status == 200 and headers["Content-Type"] == "application/zip"
            with zipfile.ZipFile(io.BytesIO(archive)) as z:
                assert "site.sqlite" in z.namelist() and "manifest.json" in z.namelist()
                assert len([n for n in z.namelist() if n.startswith("media/")]) == 7
            evil = io.BytesIO()
            with zipfile.ZipFile(evil, "w") as z: z.writestr("../escape.txt", "bad")
            assert request("/admin/backups", {"csrf": csrf, "action": "restore", "confirm_restore": 1}, {"backup": ("bad.zip", "application/zip", evil.getvalue())})[0] == 422
            contacts["street"] = "После копии"
            assert request("/admin/edit?section=contacts", contacts)[0] == 200
            for photo in (Path(directory) / "uploads").iterdir(): photo.unlink()
            status, html, _ = request("/admin/backups", {"csrf": csrf, "action": "restore", "confirm_restore": 1}, {"backup": ("full.zip", "application/zip", archive)})
            assert status == 200 and "Копия восстановлена" in html, re.findall(r'<p class="admin__message"[^>]*>(.*?)</p>', html)
            assert "Новый адрес" in request("/")[1] and "После копии" not in request("/")[1]
            assert 'Тестовая фотография' in request('/')[1] and 'Изменённый демо-текст' in request('/')[1]
            assert 'title="Клуб &lt;кофе&gt;"' in request('/')[1] and '#social-vk' in request('/')[1]
            assert len(list((Path(directory) / "uploads").iterdir())) == 7
            assert len(list((Path(directory) / "backups").glob("*.zip"))) == 2
            login_html = request("/admin")[1]
            assert "Вход в админку" in login_html
            assert request("/admin/products/reorder", {"csrf": "old", "category": "coffee", "version": version, "ids": json.dumps(ordered)})[0] == 401
            assert len(list((Path(directory) / 'backups').glob('auto-backup-*.zip'))) == 1
            # Чистка ограничена автоматическими архивами; ручная копия сохраняется.
            command = 'require "app/core/bootstrap.php"; for ($i=0; $i<6; $i++) { $copy=createBackup(true,true); pruneAutomaticBackups($copy); }'
            subprocess.run(['php'] + extension_flags + ['-r', command], cwd=ROOT, env=env, check=True, capture_output=True)
            assert len(list((Path(directory) / 'backups').glob('auto-backup-*.zip'))) == 5
            assert len(list((Path(directory) / 'backups').glob('backup-*.zip'))) == 1
            logged_in = request('/admin/login', {'csrf': token(login_html), 'username': 'testadmin', 'password': password})[1]
            copies_page = request('/admin/backups')[1]
            assert 'Автокопии' in copies_page and 'Автокопий пока нет' not in copies_page
            auto_name = next((Path(directory) / 'backups').glob('auto-backup-*.zip')).name
            status, downloaded, _ = request('/admin/backups', {'csrf': token(copies_page), 'action': 'download', 'filename': auto_name}, raw=True)
            assert status == 200 and downloaded.startswith(b'PK')
            assert request('/admin/backups', {'csrf': token(copies_page), 'action': 'download', 'filename': '../site.sqlite'})[0] == 422
            login_html = request('/admin/logout', {'csrf': token(logged_in)})[1]
            csrf_login = token(login_html)
            for attempt in range(5):
                assert request("/admin/login", {"csrf": csrf_login, "username": "testadmin", "password": "wrong"})[0] == 422
            assert request("/admin/login", {"csrf": csrf_login, "username": "testadmin", "password": password})[0] == 429
            print("PASS: isolated migration, login, password change/session revocation, CSRF, private paths, catalog CRUD, demo reviews/photos, WebP/retina, validation, dates, SEO, backup/restore")
        finally:
            if "db" in locals(): db.close()
            process.terminate()
            process.wait(timeout=5)
            if __import__("sys").exc_info()[0]: print((Path(directory) / "server.log").read_text(encoding="utf-8", errors="replace")[-3500:])


if __name__ == "__main__":
    run()
