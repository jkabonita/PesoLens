"""Check the running local app and write a public, credential-free report."""
from pathlib import Path
from collections import Counter
import json
import sqlite3
import httpx
from bs4 import BeautifulSoup

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'outputs/pesolens-2026-12-12'
routes=['/','/wages','/economy','/exchange','/budgets','/banks','/fuel','/news','/taxes','/location','/sources','/api/v1/money','/api/v1/dashboard?region=I','/exports/money.csv','/exports/regional-data.csv','/up']
report={'checked_on':'2026-12-12','routes':{}}
with httpx.Client(base_url='http://127.0.0.1:8000',timeout=30) as client:
 for path in routes:
  response=client.get(path)
  report['routes'][path]=response.status_code
  assert response.status_code==200,(path,response.status_code)
  if path in ['/','/wages','/economy','/exchange','/budgets','/banks','/fuel','/news','/taxes','/location','/sources']:
   assert BeautifulSoup(response.content,'lxml').find('h1'),path
 data=client.get('/api/v1/money').json()
 report['latest_view_counts']={key:len(data[key]) for key in ['fx','economy','budgets','bank_fees','institutions','transfers','savings','fuel','fuel_news','news','documents','sources']}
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
(OUT/'http-verification.json').write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps(report))
