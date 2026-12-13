"""Generate a temporary local visual audit; not a public application page."""
from pathlib import Path
from html import escape
import json

ROOT=Path(__file__).resolve().parents[1]
rows=json.loads((ROOT/'apps/laravel/resources/data/brandmarks.json').read_text(encoding='utf-8'))
cards=[]
for row in rows:
    if not row['url'].startswith('/'):continue
    cards.append('<article><img class="'+('dark' if row.get('dark_background') else '')+'" src="'+escape(row['url'],quote=True)+'"><p>'+escape(row['name'])+'</p></article>')
html='<!doctype html><html lang="en"><meta charset="utf-8"><title>Local identity audit</title><style>body{font:12px Arial;background:#eef2e8;margin:12px}main{display:grid;grid-template-columns:repeat(7,1fr);gap:8px}article{padding:8px;background:white;border:1px solid #cdd6c4;border-radius:8px;height:105px;text-align:center}img{width:110px;height:55px;object-fit:contain;padding:5px;box-sizing:border-box}.dark{background:#23443a;border-radius:5px}p{margin:8px 0;font-size:11px;line-height:1.2}</style><main>'+''.join(cards)+'</main></html>'
(ROOT/'apps/laravel/public/brandmark-review.html').write_text(html,encoding='utf-8')
