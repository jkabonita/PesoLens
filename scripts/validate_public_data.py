"""Validate deployable public snapshots and their locally served identity assets."""
import hashlib
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def validate():
    research = json.loads((ROOT / 'apps/laravel/database/data/research.json').read_text(encoding='utf-8'))
    assert research['compiled_as_of'] and research['rates'] and research['thresholds']
    assert len({r['region'] for r in research['rates']}) >= 17
    for row in research['rates']:
        assert 0 < float(row['daily_min_php']) <= float(row['daily_max_php'])
        assert row['source_url'].startswith('https://')
    snapshot = json.loads((ROOT / 'outputs/pesolens-2026-12-12/money-data.json').read_text(encoding='utf-8'))
    assert snapshot['records'] and snapshot['sources']
    for row in snapshot['records']:
        assert row['source_url'].startswith('https://') and row['source_name'] and row['checked_at']
        assert row['kind'] and row['key'] and row['title']
        assert len(row['title']) <= 500
    catalog = json.loads((ROOT / 'apps/laravel/resources/data/brandmarks.json').read_text(encoding='utf-8'))
    for row in catalog:
        assert row['url'].startswith('/assets/institutions/')
        asset = ROOT / 'apps/laravel/public' / row['url'].lstrip('/')
        assert asset.resolve().parent == (ROOT / 'apps/laravel/public/assets/institutions').resolve()
        assert asset.is_file(), row['name']
        assert hashlib.sha256(asset.read_bytes()).hexdigest() == row['sha256'], row['name']
    print(json.dumps({'public_records': len(snapshot['records']), 'verified_images': len(catalog), 'status': 'passed'}))


if __name__ == '__main__':
    validate()
