from pathlib import Path
import re
root=Path(__file__).resolve().parents[1]
p=root/'apps/laravel/resources/views/dashboard.blade.php'
s=p.read_text(encoding='utf-8').replace('SahodCheck','PesoLens').replace('<span>Sahod<span class="brand-light">Check</span>','<span>Peso<span class="brand-light">Lens</span>')
s=re.sub(r'(?:<a href="/">Money dashboard</a>)+','<a href="/">Money dashboard</a>',s)
if 'href="/">Money dashboard</a>' not in s:s=s.replace('<nav aria-label="Main navigation">','<nav aria-label="Main navigation"><a href="/">Money dashboard</a>',1)
s=s.replace('<title>PesoLens · Your sahod. A clearer picture.</title>','<title>PesoLens · Wages & living costs</title>')
s=s.replace('?v=3','?v=4')
if 'assets/money.js' not in s:s=s.replace('</head>','<script src="{{ asset(\'assets/money.js\') }}?v=1" defer></script></head>')
p.write_text(s,encoding='utf-8')
p=root/'apps/laravel/resources/views/money.blade.php'
s=p.read_text(encoding='utf-8')
s=s.replace("parse($source->checked_at)","parse($source->checked_at, 'UTC')").replace("parse($source->next_check_at)","parse($source->next_check_at, 'UTC')")
s=s.replace("substr($bank['checked_at'],0,10)","\\Carbon\\Carbon::parse($bank['checked_at'], 'UTC')->timezone('Asia/Manila')->toDateString()")
s=s.replace("substr($story['checked_at'],0,10)","\\Carbon\\Carbon::parse($story['checked_at'], 'UTC')->timezone('Asia/Manila')->toDateString()")
s=s.replace('<div class="board-bottom">','<small class="board-art-note">Decorative line · not historical rate data</small><div class="board-bottom">') if 'board-art-note' not in s else s
warning="@if($fx_stale)<p class=\"data-warning\">The available FX bulletin is older than four days or unavailable. Check its source date before using the conversion.</p>@endif"
s=s.replace(warning+'<div class="converter">','<div class="converter">'+warning)
if 'fx_stale' not in s:s=s.replace('<div class="converter">','<div class="converter">'+warning)
p.write_text(s,encoding='utf-8')
p=root/'apps/laravel/public/assets/money.css'
s=p.read_text(encoding='utf-8')
if '.board-art-note{' not in s:s+='\n.money-page main{overflow:clip;min-width:0}.board-art-note{display:block;color:#bdccba;font-size:8px;letter-spacing:.2px;margin:5px 0 12px}.money-page .health-table{min-width:0}\n'
p.write_text(s,encoding='utf-8')
p=root/'apps/laravel/resources/views/partials/landing-and-calculator.blade.php'
s=p.read_text(encoding='utf-8').replace('action="/#overview"','action="/wages#overview"')
p.write_text(s,encoding='utf-8')
p=root/'apps/laravel/tests/Feature/SahodCheckTest.php'
s=p.read_text(encoding='utf-8').replace("$this->get('/')","$this->get('/wages')")
p.write_text(s,encoding='utf-8')
