"""Миграция 6: исходные тексты обновляются, авторские правки сохраняются."""
import json
import os
from pathlib import Path
import sqlite3
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='coffee-review-') as directory:
    env = dict(os.environ, APP_DATA_DIR=directory)
    def migrate():
        subprocess.run(['php', 'bin/migrate.php'], cwd=root, env=env, check=True, capture_output=True)
    migrate()
    db = sqlite3.connect(Path(directory) / 'site.sqlite')
    db.execute('DELETE FROM schema_version WHERE version>=6')
    old_title = 'Место для паузы и встреч'
    custom_lead = '<strong>Наш собственный текст</strong>'
    old_details = 'Для работы есть общий стол с розетками и Wi-Fi. Для разговоров и встреч есть отдельные столики.'
    for key, text, inline in [('copy-31', old_title, False), ('copy-32', custom_lead, True), ('copy-33', old_details, False)]:
        payload = json.loads(db.execute("SELECT payload FROM records WHERE kind='content' AND id=?", (key,)).fetchone()[0])
        payload['text'] = text
        if inline: payload['format'] = 'inline'
        db.execute("UPDATE records SET payload=? WHERE kind='content' AND id=?", (json.dumps(payload, ensure_ascii=False), key))
    for key, name in [('nav-3', 'Как добраться'), ('custom-contacts', 'Позвонить нам')]:
        db.execute("INSERT OR REPLACE INTO records VALUES('navigation', ?, ?, 10, 1)", (key, json.dumps({'name': name, 'target': '#contacts'}, ensure_ascii=False)))
    db.commit()
    migrate()
    def record(kind, key):
        return json.loads(db.execute('SELECT payload FROM records WHERE kind=? AND id=?', (kind, key)).fetchone()[0])
    assert record('content', 'copy-31')['text'] == 'Кофейня для встреч и работы'
    assert record('content', 'copy-32')['text'] == custom_lead
    assert record('content', 'copy-32')['format'] == 'inline'
    assert record('content', 'copy-33')['text'] != old_details
    assert record('navigation', 'nav-3')['target'] == '#location'
    assert record('navigation', 'custom-contacts')['target'] == '#contacts'
    before = db.execute('SELECT * FROM records ORDER BY kind,id').fetchall()
    migrate()
    assert before == db.execute('SELECT * FROM records ORDER BY kind,id').fetchall()
    assert db.execute('SELECT COUNT(*) FROM schema_version WHERE version=6').fetchone()[0] == 1
    db.close()
print('PASS: migration 6 updates defaults, preserves inline/custom text and links, remains idempotent')
