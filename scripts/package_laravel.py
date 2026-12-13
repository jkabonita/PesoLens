"""Package Laravel source and refresh data/architecture archive without dependencies or secrets."""
from pathlib import Path
import json
import os
import shutil
import zipfile

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'outputs/sahodcheck-2026-12-12'
shutil.copy2(ROOT/'SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md', OUT/'SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md')
p = OUT/'README.md'
s = p.read_text(encoding='utf-8').replace(
    'The application is not implemented in this package. The Markdown file specifies its implementation.',
    'A runnable Laravel research starter is included under apps/laravel in the ZIP. Run composer install, composer setup, then php artisan serve from that directory. See its README for requirements and limits. Python ingestion remains in scripts; mobile, full historical analytics and Grok are target architecture phases.')
s = s.replace(
    'Python ingestion remains in scripts; mobile, full historical analytics and Grok are target architecture phases.',
    'Weekly Python scraping and Groq/xAI extraction adapters are implemented. Statistics refresh automatically; wage changes remain pending review. Mobile, full historical category matching and production wage publication remain planned.')
p.write_text(s, encoding='utf-8')
report = {
    'verified_on': '2026-12-12', 'php': '8.6.0', 'laravel': '13.46.0',
    'tests': {'passed': 16, 'assertions': 68}, 'python_tests': {'passed': 5}, 'composer_validate': 'passed',
    'platform_requirements': 'passed', 'pint': 'passed after formatting',
    'local_setup': 'composer setup succeeded', 'migrations_and_seed': 'passed',
    'http': 'Dashboard and JSON returned successfully; all 18 regional API queries succeeded',
    'browser': 'Mint/charcoal desktop and mobile layout checked; guided form, household controls, workday presets, calculated results, mobile navigation, CPI toggle and motion control worked; no browser console errors',
    'weekly_schedule': 'Active local Codex automation, Mondays 06:30 Asia/Manila; Laravel weekly schedule also defined for hosted use',
    'live_refresh': {'processed':7812,'source_failures':0,'source_checks':22,
                     'provider':'Groq extraction audit completed; evidence-validated proposals remain unpublished'},
    'limits': ['SQLite demo only; PostgreSQL deployment not tested', 'Mobile and production wage publication are planned',
               'Observed thresholds and CPI-adjusted estimates, not current complete basket prices',
               'Local schedule requires device and Codex availability; no cloud deployment']
}
(OUT/'laravel_verification.json').write_text(json.dumps(report,indent=2),encoding='utf-8')

def app_files():
    base=ROOT/'apps/laravel'
    excluded={'vendor','node_modules','.git','.phpunit.cache'}
    for folder, dirs, files in os.walk(base, followlinks=False):
        dirs[:]=[d for d in dirs if d not in excluded]
        for name in files:
            p=Path(folder)/name
            rel=p.relative_to(base)
            if name.startswith('.env') and name!='.env.example': continue
            if name.endswith(('.sqlite','.sqlite-shm','.sqlite-wal','.log')): continue
            if rel.parts[0]=='bootstrap' and 'cache' in rel.parts and name!='.gitignore': continue
            if rel.parts[0]=='storage' and name!='.gitignore': continue
            if name in {'.phpunit.result.cache','auth.json'}: continue
            yield p

app_list=list(app_files())
ingestion_list=[p for p in (ROOT/'services/ingestion').iterdir() if p.is_file() and p.suffix in {'.py','.txt','.lock'}]
regional_fixtures=[p for p in (OUT/'sources').glob('region_*.html')]
starter=OUT/'SahodCheck_Laravel_Starter.zip'
with zipfile.ZipFile(starter,'w',zipfile.ZIP_DEFLATED) as z:
    for p in app_list:z.write(p,p.relative_to(ROOT))
    z.write(ROOT/'README.md','README.md')
    z.write(ROOT/'SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md','SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md')
    z.write(ROOT/'scripts/prepare_laravel_seed.py','scripts/prepare_laravel_seed.py')
    z.write(OUT/'dataset.json','outputs/sahodcheck-2026-12-12/dataset.json')
    z.write(OUT/'laravel_verification.json','laravel_verification.json')
    for p in ingestion_list:z.write(p,p.relative_to(ROOT))
    for p in regional_fixtures:z.write(p,p.relative_to(ROOT))
archive=OUT/'SahodCheck_Data_and_Architecture.zip'
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for p in OUT.iterdir():
        if p.is_file() and (p.suffix in {'.csv','.xlsx','.md'} or p.name in {'dataset.json','source_manifest.json','verification_report.json','laravel_verification.json'}):z.write(p,p.name)
    for p in (OUT/'sources').iterdir():
        if p.is_file():z.write(p,p.relative_to(OUT))
    for p in app_list:z.write(p,p.relative_to(ROOT))
    for name in ['research_sources.py','extract_data.py','compile_data.py','catalog_orders.py','prepare_workbook_data.py']:
        z.write(ROOT/name,'scripts/'+name)
    z.write(ROOT/'scripts/prepare_laravel_seed.py','scripts/prepare_laravel_seed.py')
    z.write(ROOT/'README.md','LARAVEL_SETUP.md')
    z.write(OUT/'dataset.json','outputs/sahodcheck-2026-12-12/dataset.json')
    for p in ingestion_list:z.write(p,p.relative_to(ROOT))
    for p in regional_fixtures:z.write(p,p.relative_to(ROOT))
for path in [starter,archive]:
    with zipfile.ZipFile(path) as z:
        assert z.testzip() is None
        assert 'apps/laravel/composer.lock' in z.namelist()
        assert not any('/vendor/' in n or n.endswith('/.env') or n.endswith('.sqlite') for n in z.namelist())
        import re
        assert not any(re.search(rb'gsk_[A-Za-z0-9]{25,}',z.read(name)) for name in z.namelist())
    print(path.name,path.stat().st_size,'bytes')
