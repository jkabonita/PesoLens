"""Check the running local app and write a public, credential-free report."""
from pathlib import Path
from collections import Counter
import json
import hashlib
import sqlite3
from datetime import datetime, timedelta, timezone
import httpx
from bs4 import BeautifulSoup

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'outputs/pesolens-2026-12-12'
pages=['/','/wages','/economy','/exchange','/budgets','/banks','/fuel','/news','/crypto','/taxes','/location','/sources','/about']
routes=pages+['/api/v1/money','/api/v1/dashboard?region=I','/exports/money.csv','/exports/regional-data.csv','/up']
report={'checked_on':datetime.now(timezone(timedelta(hours=8))).date().isoformat(),'routes':{}}
navigation=None
with httpx.Client(base_url='http://127.0.0.1:8000',timeout=30) as client:
 for path in routes:
  response=client.get(path)
  report['routes'][path]=response.status_code
  assert response.status_code==200,(path,response.status_code)
  if path in pages:
   page=BeautifulSoup(response.content,'lxml');assert page.find('h1'),path
   current=[(a.get('href'),a.get_text(strip=True)) for a in page.select('nav[aria-label="Main navigation"] a')]
   if navigation is None:navigation=current
   assert current==navigation and len(current)==9,('shared navigation',path)
   assert page.select_one('a[href="/about"]'),path
   assert len(page.select('main'))==1 and len(page.select('footer'))==1,path
   assert all(img['src'].startswith('/assets/') for img in page.select('[data-source-logo]')),path
 data=client.get('/api/v1/money').json()
 report['latest_view_counts']={key:len(data[key]) for key in ['fx','economy','budgets','bank_fees','institutions','transfers','savings','fuel','fuel_news','news','documents','sources']}
 report['publisher_connections']=len(data['publishers'])
 report['shared_navigation']=f'passed on all {len(pages)} pages'
 report['source_issues']=[{'name':r['name'],'status':r['status'],'url':r['url']} for r in data['sources'] if r['status']!='ok']
 report['fx_bulletin']=data['fx_date']
 report['fuel_latest']=max((r['period'] for r in data['fuel']),default=None)
 report['schedule']=data['schedule']
 result=client.post('/api/v1/taxes/calculate',json={'gross':30000,'basic':30000})
 assert result.status_code==200
 assert result.json()['amounts']['take_home']==26542.45
 report['tax_30000_monthly_take_home']=result.json()['amounts']['take_home']
db=sqlite3.connect('file:'+str(ROOT/'apps/laravel/database/database.sqlite')+'?mode=ro',uri=True)
report['sqlite']={'journal_mode':db.execute('pragma journal_mode').fetchone()[0],'integrity':db.execute('pragma integrity_check').fetchone()[0]}
assert report['sqlite']=={'journal_mode':'wal','integrity':'ok'}
db.close()
catalog=json.loads((ROOT/'apps/laravel/resources/data/brandmarks.json').read_text(encoding='utf-8'))
for identity in catalog:
 assert identity['url'].startswith('/assets/institutions/')
 asset=ROOT/'apps/laravel/public'/identity['url'].lstrip('/')
 assert asset.is_file() and hashlib.sha256(asset.read_bytes()).hexdigest()==identity['sha256'],identity['name']
report['verified_local_identity_images']=len(catalog)
(OUT/'http-verification.json').write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8',newline='\n')
print(json.dumps(report))
