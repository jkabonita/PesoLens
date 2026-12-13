"""Verify packaged data setup in a temporary SQLite database, without scraping."""
from pathlib import Path
import base64
import json
import os
import shutil
import sqlite3
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
APP = ROOT / 'apps/laravel'
snapshot = json.loads((ROOT / 'outputs/pesolens-2026-12-12/money-data.json').read_text(encoding='utf-8'))
php = shutil.which('php')
if not php:
    raise SystemExit('PHP is required for setup verification.')

with tempfile.TemporaryDirectory(prefix='pesolens-setup-') as directory:
    database = Path(directory) / 'verification.sqlite'
    database.touch()
    environment = {**os.environ, 'APP_ENV': 'testing', 'APP_DEBUG': 'false',
                   'APP_KEY': 'base64:' + base64.b64encode(bytes(32)).decode(),
                   'APP_CONFIG_CACHE': str(Path(directory) / 'config.php'),
                   'DB_CONNECTION': 'sqlite', 'DB_DATABASE': str(database), 'DB_URL': '',
                   'CACHE_STORE': 'array', 'SESSION_DRIVER': 'array', 'QUEUE_CONNECTION': 'sync',
                   'GROK_ENABLED': 'false', 'GROK_API_KEY': '', 'GROQ_API_KEY': ''}
    result = subprocess.run([php, 'artisan', 'sahod:setup', '--no-interaction'], cwd=APP,
                            env=environment, capture_output=True, text=True, timeout=120)
    if result.returncode:
        raise SystemExit(result.stdout + result.stderr)
    connection = sqlite3.connect(database)
    tables = ['wage_rates', 'thresholds', 'cpi_observations', 'research_observations', 'money_records', 'money_sources']
    counts = {table: connection.execute('SELECT COUNT(*) FROM ' + table).fetchone()[0] for table in tables}
    assert all(counts.values()), counts
    assert counts['money_records'] == len(snapshot['records']), counts
    assert counts['money_sources'] == len(snapshot['sources']), counts
    connection.close()
    print(json.dumps({'isolated_setup': 'passed', 'network_scraping': False, 'tables': counts}))
