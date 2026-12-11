"""Export the public database snapshot and a reproducible, credential-free source ZIP."""
from pathlib import Path
import json,os,re,sqlite3,zipfile
import httpx

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'outputs/pesolens-2026-12-12';OUT.mkdir(exist_ok=True,parents=True)
db=sqlite3.connect('file:'+str(ROOT/'apps/laravel/database/database.sqlite')+'?mode=ro',uri=True)
db.row_factory=sqlite3.Row
records=[]
for row in db.execute('select payload,checked_at from money_records order by kind,period desc'):
    item=json.loads(row['payload']);item['checked_at']=row['checked_at'].replace(' ','T')+'Z';records.append(item)
sources=[]
for row in db.execute('select * from money_sources order by cadence,name'):
    item=dict(row)
    for field in ['checked_at','next_check_at']:item[field]=item[field].replace(' ','T')+'Z'
    sources.append(item)
db.close()
snapshot={'brand':'PesoLens','compiled_on':'2026-12-12','records':records,'sources':sources,
          'limitations':['Senate, ABS-CBN, BusinessMirror, Panay News and Maya source access restricted or unavailable','Pag-IBIG circular challenge; reviewed calculator assumption labelled','Not every bank product, wallet channel or perk is verified','No confirmed three-product news fuel adjustment passed the current checks','Budget stages and source periods are distinct','Reference FX excludes retail fees','Some institution sites restrict images; unavailable logos retain labelled initials','Local automation requires device and Codex availability']}
(OUT/'money-data.json').write_text(json.dumps(snapshot,ensure_ascii=False,indent=2),encoding='utf-8',newline='\n')
for url,name in [('/exports/money.csv','PesoLens_Money_Data.csv'),('/exports/regional-data.csv','PesoLens_Regional_Data.csv')]:
    response=httpx.get('http://127.0.0.1:8000'+url,timeout=30);response.raise_for_status();(OUT/name).write_bytes(response.content)
(OUT/'PESOLENS_SYSTEM_ARCHITECTURE.md').write_text((ROOT/'PESOLENS_SYSTEM_ARCHITECTURE.md').read_text(encoding='utf-8'),encoding='utf-8',newline='\n')

excluded={'vendor','node_modules','.git','.phpunit.cache','__pycache__','.pytest_cache'}
files=[]
app=ROOT/'apps/laravel'
for folder,dirs,names in os.walk(app):
    dirs[:]=[d for d in dirs if d not in excluded]
    for name in names:
        p=Path(folder)/name;rel=p.relative_to(app)
        if name.startswith('.env') and name!='.env.example':continue
        if name.endswith(('.sqlite','.sqlite-shm','.sqlite-wal','.log')) or name in {'.phpunit.result.cache','auth.json'}:continue
        if rel.parts[0]=='storage' and name!='.gitignore':continue
        if rel.parts[0]=='bootstrap' and 'cache' in rel.parts and name!='.gitignore':continue
        files.append((p,p.relative_to(ROOT)))
for p in (ROOT/'services/ingestion').iterdir():
    if p.is_file() and p.suffix in {'.py','.txt','.lock','.json'}:files.append((p,p.relative_to(ROOT)))
for name in ['LICENSE','.gitignore','README.md','ARCHITECTURE.md','PESOLENS_SYSTEM_ARCHITECTURE.md','SAHODCHECK_SYSTEM_ARCHITECTURE_PROMPT.md','scripts/prepare_laravel_seed.py','scripts/package_pesolens.py','scripts/verify_pesolens_setup.py','scripts/verify_portal.py','scripts/verify_staged_files.py','scripts/discover_brandmarks.py','scripts/refresh_brandmarks.py']:
    files.append((ROOT/name,Path(name)))
original=ROOT/'outputs/sahodcheck-2026-12-12'
for name in ['dataset.json','source_manifest.json','SahodCheck_PH_Regional_Data.xlsx']:
    if (original/name).exists():files.append((original/name,(original/name).relative_to(ROOT)))
for p in (original/'sources').glob('region_*.html'):files.append((p,p.relative_to(ROOT)))
for p in OUT.iterdir():
    if p.suffix in {'.json','.csv','.md'}:files.append((p,p.relative_to(ROOT)))
archive=OUT/'PesoLens_Laravel_Python_and_Data.zip'
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for p,name in files:z.write(p,str(name).replace('\\','/'))
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    assert not any('/vendor/' in name or name.endswith('/.env') or '.sqlite' in name for name in z.namelist())
    for required in ['services/ingestion/news_sources.json','scripts/refresh_brandmarks.py','apps/laravel/app/Services/InstitutionBranding.php','apps/laravel/resources/data/brandmark-health.json']:
        assert required in z.namelist(),required
    for identity in json.loads(z.read('apps/laravel/resources/data/brandmarks.json')):
        assert 'apps/laravel/public'+identity['url'] in z.namelist(),identity['name']
    for name in z.namelist():
        if name.endswith(('.php','.py','.json','.md','.txt','.example','.js','.html','.csv')):
            assert not re.search(rb'(?:gsk_[A-Za-z0-9]{25,}|xai-[A-Za-z0-9]{25,})',z.read(name)), 'Credential-shaped content in '+name
print(json.dumps({'archive':str(archive),'bytes':archive.stat().st_size,'public_records':len(records),'sources':len(sources),'file_count':len(files)}))
