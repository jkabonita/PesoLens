from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
import hashlib, json, sys
import httpx
from bs4 import BeautifulSoup

OUT=Path('outputs/pesolens-research');OUT.mkdir(parents=True,exist_ok=True)
URLS=sys.argv[1:] or [
 'https://www.bsp.gov.ph/Statistics/Financial%20Markets%20Reference%20Exchange%20Rate%20Bulletin.pdf',
 'https://www.bsp.gov.ph/statistics/external/day99_data.aspx',
 'https://www.bsp.gov.ph/SitePages/Statistics/ExchangeRate.aspx',
 'https://www.dbm.gov.ph/index.php/budget-documents',
 'https://www.senate.gov.ph/rss.asp',
 'https://www.doe.gov.ph/',
 'https://www.gotyme.com.ph/move-money',
 'https://www.mayabank.ph/savings/',
 'https://www.maribank.ph/product/savings',
 'https://psa.gov.ph/',
 'https://ipwho.is/',
]
def inspect(url):
 try:
  r=httpx.get(url,timeout=35,follow_redirects=True,headers={'User-Agent':'PesoLens/1.0 source research'})
  key=hashlib.sha256(url.encode()).hexdigest()[:12]; p=OUT/key
  p.with_suffix('.raw').write_bytes(r.content)
  soup=BeautifulSoup(r.text,'lxml') if 'pdf' not in r.headers.get('content-type','') else None
  if soup:
   for el in soup(['script','style']):el.decompose()
   p.with_suffix('.txt').write_text(soup.get_text(' ',strip=True),encoding='utf-8')
  row={'url':url,'final':str(r.url),'status':r.status_code,'type':r.headers.get('content-type'),'size':len(r.content),'file':str(p),'title':soup.title.get_text() if soup and soup.title else '', 'links':[{'text':a.get_text(' ',strip=True)[:120],'url':a.get('href')} for a in soup.select('a[href]') if any(k in (a.get_text(' ',strip=True)+' '+a.get('href','')).lower() for k in ['budget','2026','2027','interest','fee','instapay','api','savings','oil','fuel','transfer','statistic','rss','news','inflation','gdp','unemploy'])][:65] if soup else []}
  p.with_suffix('.json').write_text(json.dumps(row,indent=2),encoding='utf-8');return row
 except Exception as e:return {'url':url,'error':str(e)}
for row in ThreadPoolExecutor(max_workers=4).map(inspect,URLS):print(json.dumps(row,ensure_ascii=True))
