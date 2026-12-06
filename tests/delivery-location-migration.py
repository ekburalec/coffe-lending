"""Миграция 7: подпись самовывоза, сохранность правок и повторный запуск."""
import json
import os
from pathlib import Path
import sqlite3
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='coffee-delivery-') as directory:
    env = dict(os.environ, APP_DATA_DIR=directory)

    def migrate():
        subprocess.run(['php', 'bin/migrate.php'], cwd=root, env=env, check=True, capture_output=True)

    migrate()
    db = sqlite3.connect(Path(directory) / 'site.sqlite')

    def record():
        return json.loads(db.execute("SELECT payload FROM records WHERE kind='content' AND id='copy-39'").fetchone()[0])

    assert record()['text'] == 'Как нас найти'
    for text, inline, expected in [
        ('Выбрать напитки и десерты', False, 'Как нас найти'),
        ('Выбрать десерты', False, 'Как нас найти'),
        ('Наш адрес', False, 'Наш адрес'),
        ('<strong>Наш адрес</strong>', True, '<strong>Наш адрес</strong>'),
    ]:
        payload = record()
        payload.update(text=text, format='inline' if inline else 'text')
        db.execute("UPDATE records SET payload=? WHERE kind='content' AND id='copy-39'", (json.dumps(payload, ensure_ascii=False),))
        db.execute('DELETE FROM schema_version WHERE version>=7')
        db.commit()
        migrate()
        assert record()['text'] == expected
        before = db.execute('SELECT * FROM records ORDER BY kind,id').fetchall()
        migrate()
        assert before == db.execute('SELECT * FROM records ORDER BY kind,id').fetchall()
    assert db.execute('SELECT MAX(version) FROM schema_version').fetchone()[0] == 9
    db.close()
print('PASS: migration 7 updates defaults, preserves custom/inline text, remains idempotent')
