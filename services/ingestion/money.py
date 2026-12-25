"""Bounded official-source ingestion with persistent seven-day HTTP cache."""
from __future__ import annotations
import argparse, hashlib, io, json, re, time
from concurrent.futures import ThreadPoolExecutor
from tempfile import NamedTemporaryFile, TemporaryDirectory
from contextlib import closing
from datetime import datetime, timedelta, timezone
from pathlib import Path
from urllib.parse import urlparse, urljoin
from zipfile import ZipFile
from xml.etree import ElementTree as ET
import httpx
from bs4 import BeautifulSoup
from pypdf import PdfReader
from crawl4ai_client import CloudCrawler, html_source, needs_rendering

NOW=lambda:datetime.now(timezone.utc)
HOSTS={'www.bsp.gov.ph','www.dbm.gov.ph','doe.gov.ph','d24qbtp4vooyzi.cloudfront.net','www.gotyme.com.ph','www.maribank.ph','www.ownbank.com','www.mayabank.ph','www.senate.gov.ph','www.pna.gov.ph','budget-transparency-portal.senate.gov.ph','data.gmanetwork.com','www.gmanetwork.com','www.philstar.com','bworldonline.com','www.bworldonline.com','www.abs-cbn.com','business.inquirer.net','bir-cms-ws.bir.gov.ph','www.bir.gov.ph','www.sss.gov.ph','www.philhealth.gov.ph','www.pagibigfund.gov.ph','www.treasury.gov.ph'}
for source in json.loads(Path(__file__).with_name('news_sources.json').read_text(encoding='utf-8')):
 HOSTS.update(source['hosts']);HOSTS.add(urlparse(source['url']).hostname)
HOSTS.update({'crypto-data-aggregator.modelcontextprotocol.name','api.coingecko.com','api.coinpaprika.com'})
for source in json.loads(Path(__file__).with_name('section_sources.json').read_text(encoding='utf-8')):
 host=urlparse(source['url']).hostname;HOSTS.update({host,host.removeprefix('www.'),'www.'+host.removeprefix('www.')})
BSP='https://www.bsp.gov.ph'
FX=BSP+'/Statistics/RERB/RERB.xlsx'
NS={'s':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}

def clean(value):return ' '.join(str(value).split())
def soup(content):
 if isinstance(content,bytes):
  try:content=content.decode('utf-8')
  except UnicodeDecodeError:content=content.decode('cp1252',errors='replace')
 s=BeautifulSoup(content,'lxml')
 for n in s(['script','style','nav','header','footer']):n.decompose()
 return s
def text(content):return clean(soup(content).get_text(' ',strip=True))
def number(value):
 try:return float(str(value).replace(',','').strip())
 except (ValueError,TypeError):return None
def xlsx_rows(content,sheet='sheet1.xml'):
 with ZipFile(io.BytesIO(content)) as z:
  if sum(p.file_size for p in z.infolist())>20_000_000:raise ValueError('Workbook uncompressed size exceeded')
  shared=[''.join(n.itertext()) for n in ET.fromstring(z.read('xl/sharedStrings.xml'))] if 'xl/sharedStrings.xml' in z.namelist() else []
  rows=[]
  for row in ET.fromstring(z.read('xl/worksheets/'+sheet)).findall('.//s:row',NS):
   values={}
   for cell in row:
    v=cell.find('s:v',NS);value=v.text if v is not None else ''
    if cell.get('t')=='s' and value:value=shared[int(value)]
    if cell.get('t')=='inlineStr':value=''.join(cell.find('s:is',NS).itertext())
    values[re.sub(r'\d','',cell.get('r',''))]=value
   rows.append(values)
  return rows

def parse_fx(content):
 rows=xlsx_rows(content)
 if 'REFERENCE EXCHANGE RATE BULLETIN' not in ' '.join(str(r) for r in rows[:5]):raise ValueError('FX workbook title changed')
 day=None
 for r in rows[:7]:
  for v in r.values():
   try:day=datetime.strptime(v,'%d %B %Y').date().isoformat()
   except ValueError:pass
 if not day or day>NOW().astimezone(timezone(timedelta(hours=8))).date().isoformat():raise ValueError('Invalid FX publication date')
 result=[]
 for row in rows:
  code=row.get('D','');rate=number(row.get('G'))
  if re.fullmatch('[A-Z]{3}',code) and rate is not None:
   if not 0<rate<100000:raise ValueError('FX rate outside limits')
   result.append({'key':code,'period':day,'title':code,'value':round(rate,6),'unit':'PHP per 1 '+code,'country':row.get('B'),'basis':'BSP reference bulletin; retail spreads and transfer fees excluded'})
 if not {'USD','EUR','JPY','SGD'}<={r['key'] for r in result}:raise ValueError('Core currencies missing')
 return result

def atomic_write(path, data):
 with NamedTemporaryFile(dir=path.parent, delete=False) as tmp:
  temp=Path(tmp.name)
  try:
   tmp.write(data)
  except Exception:
   tmp.close();temp.unlink(missing_ok=True);raise
 try:temp.replace(path)
 finally:temp.unlink(missing_ok=True)


def cache_info(meta,body):
 try:
  old=json.loads(meta.read_text(encoding='utf-8'))
  if old['status']!='failed' and not body.is_file():return {}
  datetime.fromisoformat(old['checked_at'])
  return old
 except (OSError,ValueError,KeyError,TypeError):return {}


class Fetcher:
 def __init__(self,directory,default_ttl=None):
  self.directory=directory;directory.mkdir(parents=True,exist_ok=True);self.checks=[]
  self.crawler=CloudCrawler()
  from llamaparse_client import LlamaParser
  self.fallback=LlamaParser(directory)
  self.client=httpx.Client(timeout=15,follow_redirects=False,transport=httpx.HTTPTransport(retries=2),headers={'User-Agent':'PesoLensBot/1.0 (+public-civic-tracker; bounded cached requests)'})
  self._coingecko_requested_at=None;self._coingecko_rate_limited=False
  self.default_ttl=default_ttl
 def prefetch_feeds(self,feeds):
  # Only independent feed hosts run concurrently. Rendered pages and metered fallbacks stay serial.
  seen=set();work=[]
  for name,url,_ in feeds:
   host=urlparse(url).hostname
   if host in seen or html_source(url) or host not in HOSTS:continue
   seen.add(host);work.append((name,url))
  def prime(job):
   name,url=job
   try:self.get(name+' headlines',url,True,ttl_seconds=9000)
   except Exception:
    # get records the failure. The normal pass still owns alternate and parser decisions.
    return
  if len(work)>1:
   with ThreadPoolExecutor(max_workers=4) as pool:
    list(pool.map(prime,work))
 def pace_market_api(self,url):
  if urlparse(url).hostname!='api.coingecko.com':return
  if self._coingecko_rate_limited:raise ValueError('CoinGecko rate limit reached; remaining live requests deferred')
  if self._coingecko_requested_at is not None:
   time.sleep(max(0,15-(time.monotonic()-self._coingecko_requested_at)))
  self._coingecko_requested_at=time.monotonic()
 def render(self,name,url,daily=False,ttl_seconds=None):
  return self.get(name,url,daily,render=True,ttl_seconds=ttl_seconds)
 def get(self,name,url,daily=False,render=False,ttl_seconds=None):
  if urlparse(url).scheme!='https' or urlparse(url).hostname not in HOSTS:raise ValueError('Source is not allowlisted')
  key=hashlib.sha256(url.encode()).hexdigest();meta=self.directory/(key+'.json');body=self.directory/(key+'.bin')
  current=next((row for row in self.checks if row['url']==url),None)
  if current:
   if render and self.crawler.enabled and html_source(url) and not current.get('crawl4ai_attempted'):
    self.checks.remove(current)
   else:
    if current['status']=='failed':raise ValueError('Source already failed in this run')
    return body.read_bytes()
  old=cache_info(meta,body);ttl=ttl_seconds or self.default_ttl or (86400 if daily else 604800)
  cache_ttl=ttl
  cadence='weekly' if ttl>86400 else ('daily' if ttl>=72000 else 'hourly')
  # A transient public-API rate limit must not suppress recovery for the full data cache interval.
  if urlparse(url).hostname=='api.coingecko.com' and old.get('status')=='failed' and (old.get('status_code')==429 or '429 Too Many Requests' in old.get('message','')):
   cache_ttl=min(ttl,120)
  cooldown=old.get('crawl4ai_retry_at') and NOW()<datetime.fromisoformat(old['crawl4ai_retry_at'])
  retry_with_crawler=self.crawler.enabled and html_source(url) and (render or old.get('status') in {'failed','review'}) and not old.get('crawl4ai_attempted') and not cooldown
  if old and not retry_with_crawler and (NOW()-datetime.fromisoformat(old['checked_at'])).total_seconds()<cache_ttl:
   self.checks.append({**old,'name':name,'url':url,'cached':True,'cadence':cadence,'next_check_at':(datetime.fromisoformat(old['checked_at'])+timedelta(seconds=cache_ttl)).isoformat()})
   if old['status']=='failed':raise ValueError('Previous check failed; next scheduled retry pending')
   return body.read_bytes()
  headers={}
  if old.get('etag') and old.get('transport')!='crawl4ai':headers['If-None-Match']=old['etag']
  if old.get('last_modified') and old.get('transport')!='crawl4ai':headers['If-Modified-Since']=old['last_modified']
  if urlparse(url).hostname=='bir-cms-ws.bir.gov.ph':headers.update({'client-website-id':'2','Origin':'https://www.bir.gov.ph'})
  if '/_api/' in url:headers['Accept']='application/json;odata=nometadata'
  checked=NOW()
  row={'name':name,'url':url,'checked_at':checked.isoformat(),'next_check_at':(checked+timedelta(seconds=ttl)).isoformat(),'cadence':cadence,'cached':False}
  if old.get('crawl4ai_retry_at') and checked < datetime.fromisoformat(old['crawl4ai_retry_at']):
   row['crawl4ai_retry_at']=old['crawl4ai_retry_at']
  def cloud_page():
   row['crawl4ai_attempted']=True
   if row.get('crawl4ai_retry_at'):
    raise ValueError('Crawl4AI failed-source cooldown active; direct publisher checks continue')
   row['crawl4ai_retry_at']=(checked+timedelta(hours=12)).isoformat()
   page=self.crawler.get(url,HOSTS)
   row.pop('crawl4ai_retry_at',None)
   row.update(status='ok',transport='crawl4ai',final_url=page.final_url,crawl4ai_engine=page.engine,crawl4ai_credits=page.credits)
   return page.content
  try:
   if self.crawler.enabled and html_source(url) and (render or retry_with_crawler):content=cloud_page()
   else:
    try:
     destination=url
     for _ in range(4):
      self.pace_market_api(destination)
      response=self.client.send(self.client.build_request('GET',destination,headers=headers),stream=True)
      if response.status_code not in {301,302,303,307,308}:break
      target=urljoin(destination,response.headers.get('location',''));response.close()
      if target==destination or urlparse(target).scheme!='https' or urlparse(target).hostname not in HOSTS:raise ValueError('Publisher redirect outside approved HTTPS sources')
      destination=target
     else:raise ValueError('Too many publisher redirects')
     with closing(response) as r:
      if r.status_code==304:
       content=body.read_bytes()
       if hashlib.sha256(content).hexdigest()!=old.get('sha256'):raise ValueError('Cached source digest mismatch')
      else:
       r.raise_for_status();chunks=[];size=0
       for chunk in r.iter_bytes():
        size+=len(chunk)
        if size>12_000_000:raise ValueError('Source response size exceeded')
        chunks.append(chunk)
       content=b''.join(chunks)
      row.update(status='ok',transport='http',final_url=destination,etag=r.headers.get('etag',old.get('etag') if r.status_code==304 else None),last_modified=r.headers.get('last-modified',old.get('last_modified') if r.status_code==304 else None))
     if self.crawler.enabled and html_source(url) and needs_rendering(content):content=cloud_page()
    except (httpx.HTTPStatusError,httpx.TransportError) as error:
     if not self.crawler.enabled or not html_source(url) or (isinstance(error,httpx.HTTPStatusError) and error.response.status_code not in {403,408,429,500,502,503,504}):raise
     content=cloud_page()
   row.update(sha256=hashlib.sha256(content).hexdigest())
   row['changed']=old.get('sha256')!=row['sha256']
   if row['changed']:atomic_write(body,content)
  except Exception as e:
   if urlparse(url).hostname=='api.coingecko.com' and ((isinstance(e,httpx.HTTPStatusError) and e.response.status_code==429) or self._coingecko_rate_limited):
    self._coingecko_rate_limited=True
    row.update(status_code=429,next_check_at=(checked+timedelta(seconds=min(ttl,120))).isoformat())
   row.update(status='failed',message=type(e).__name__+': '+str(e).split('\n')[0][:170]);atomic_write(meta,json.dumps(row).encode());self.checks.append(row);raise
  atomic_write(meta,json.dumps(row).encode());self.checks.append(row);return content
 def invalid(self,name,error):
  for row in reversed(self.checks):
   if row['name']==name and row['status']=='ok':
    row.update(status='review',message='Parser needs review: '+str(error)[:180])
    if row.get('transport')=='crawl4ai':row['crawl4ai_retry_at']=(NOW()+timedelta(hours=12)).isoformat()
    atomic_write(self.directory/(hashlib.sha256(row['url'].encode()).hexdigest()+'.json'),json.dumps(row).encode());break

def parse_gotyme_transfer(content):
 t=text(content);m=re.search(r'(\d+) FREE InstaPay transfers.*?monthly.*?(?:₱|PHP|P)\s*(\d+(?:\.\d+)?) per transfer',t,re.I)
 if not m:raise ValueError('InstaPay terms changed')
 return [{'key':'gotyme-transfer','title':'GoTyme Bank','fee_php':float(m[2]),'free_transfers':int(m[1]),'free_period':'month','unlimited_free':False,'conditions':f'First {m[1]} InstaPay transfers per month free; PHP {m[2]} each afterwards. Go Rewards points may cover later fees.','perks':'GoTyme-to-GoTyme transfers free; QR Ph; mobile check deposit subject to clearing limits.','evidence':m[0]}]
def parse_gotyme_savings(content):
 t=text(content);m=re.search(r'GoalSave and earn (\d+(?:\.\d+)?)% p\.a\.',t)
 if not m:raise ValueError('GoalSave interest terms changed')
 return [{'key':'gotyme-savings','title':'GoTyme GoalSave','rate_percent':float(m[1]),'rate_type':'base','conditions':'Annual advertised gross rate on GoalSave, separate from daily spending balance. No minimum maintaining balance.','perks':'Up to five named savings goals; automatic saving; withdrawals through deposit account.','evidence':m[0]}]
def parse_mari_transfer(content):
 t=text(content)
 if not re.search('unlimited free transfers via InstaPay',t,re.I):raise ValueError('Free transfer terms changed')
 return [{'key':'maribank-transfer','title':'MariBank','fee_php':0,'free_transfers':None,'free_period':None,'unlimited_free':True,'conditions':'Official page advertises unlimited free outbound transfers via InstaPay and PESONet. Other institutions may charge incoming transfer fees.','perks':'QR Ph transfers, bills payment and prepaid-load discounts.','evidence':'unlimited free transfers via InstaPay'}]
def parse_mari_savings(content):
 t=text(content);m=re.search(r'(\d+(?:\.\d+)?)% interest p\.a\. applies.*?up to PHP([\d,]+).*?in excess of PHP[\d,]+, (\d+(?:\.\d+)?)% interest p\.a\.',t)
 if not m:raise ValueError('Savings tiers changed')
 return [{'key':'maribank-savings','title':'MariBank Savings','rate_percent':float(m[1]),'upper_rate_percent':float(m[3]),'tier_boundary_php':float(m[2].replace(',','')),'rate_type':'tiered','conditions':f'{m[1]}% p.a. for balances up to PHP {m[2]}; page quotes {m[3]}% for balances in excess. Check full tier calculation before depositing. Gross rate, credited daily; subject to withholding tax.','perks':'No maintaining balance or lock-in period; daily interest crediting.','evidence':m[0]}]
def parse_own(content):
 t=text(content);m=re.search(r'Enjoy up to (\d+(?:\.\d+)?)% p\.a\. on Savings',t)
 if not m:raise ValueError('OwnBank terms changed')
 return [{'key':'ownbank-savings','title':'OwnBank Savings','rate_percent':float(m[1]),'rate_type':'advertised maximum','conditions':'Advertised up-to savings rate. Product eligibility and full terms apply; not treated as an unconditional base rate.','perks':'No initial deposit; savings from PHP 1; no lock-in advertised.','evidence':m[0]}]

def parse_fuel(content):
 txt=clean(' '.join(p.extract_text() for p in PdfReader(io.BytesIO(content)).pages[:5]))
 d=re.search(r'As of (\d{1,2} \w+ 20\d{2})',txt)
 window=re.search(r'Domestic pump prices (decreased|increased) by:(.*?)(?:The \d|For the updated)',txt,re.I)
 if not d or not window:raise ValueError('Fuel adjustment section changed')
 day=datetime.strptime(d[1],'%d %B %Y').date().isoformat()
 sign=-1 if window[1].lower()=='decreased' else 1
 effective=re.search(r'price adjustments effective (\d{1,2} through \d{1,2} [A-Za-z]+ 20\d{2})',txt,re.I)
 rows=[]
 amount=r'(\d+(?:\.\d{1,2})?)\s*/?(?:L|liter)'
 pattern=r'\b(?:Php|P)\s*'+amount+r'(?:\s+to\s+(?:(?:Php|P)\s*)?'+amount+r')?\s+for\s+(gasoline|diesel|kerosene)\b'
 # A second currency prefix must never turn an unsupported range into a point observation.
 if len(re.findall(r'\bfor\s+(?:gasoline|diesel|kerosene)\b',window[2],re.I))!=3:
  raise ValueError('Missing or duplicate product adjustment')
 for match in re.finditer(pattern,window[2],re.I):
  first,last,product=match.groups()
  if re.search(r'(?:\bto|[-–]|\bor)\s*$',window[2][:match.start()],re.I):raise ValueError('Ambiguous fuel range')
  low,high=float(first),float(last or first)
  if not 0<low<=high<100:raise ValueError('Unexpected fuel adjustment bounds')
  row={'key':product.lower(),'period':day,'title':product.capitalize(),'unit':'PHP per liter change',
       'conditions':'Station prices vary.','evidence':window[0][:700]}
  if effective:
   row['effective_period']=effective[1]
   row['conditions']='DOE lists '+effective[1]+' as the effective period. '+row['conditions']
  if last:
   row['value_min'],row['value_max']=sorted([sign*low,sign*high])
   row['value']=None
  else:row['value']=sign*low
  rows.append(row)
 if len(rows)!=3 or {r['key'] for r in rows}!={'gasoline','diesel','kerosene'}:raise ValueError('Three distinct fuel products required')
 return rows

def table_rows(content):return [[clean(c.get_text(' ',strip=True)) for c in tr.find_all(['td','th'],recursive=False)] for tr in soup(content).select('tr')]
def parse_gdp(content):
 rows=table_rows(content);headers=next(r for r in rows if 'Item' in r);years=[x for x in headers if re.fullmatch(r'20\d{2}',x)]
 if '2018' not in text(content) or len(years)<2:raise ValueError('GDP period metadata changed')
 growth=False
 for row in rows:
  if any('Growth Rate (in percent)' in c for c in row):growth=True;continue
  if growth and 'Gross Domestic Product' in row:
   values=[number(x) for x in row[3:] if number(x) is not None]
   if len(values)!=len(years):raise ValueError('GDP columns changed')
   return [{'key':'gdp-growth','title':'Real GDP growth','period':year+('-Q1-Q3' if i>=3 else ''),'value':value,'unit':'% year on year','basis':'PSA figures republished by BSP; constant 2018 prices. Q1–Q3 is cumulative, not Q3 alone.'} for i,(year,value) in enumerate(zip(years,values))]
 raise ValueError('GDP growth row missing')
def parse_inflation(content):
 raw=content.decode('utf-8',errors='replace') if isinstance(content,bytes) else content
 observations=re.findall(r'\[new Date\((20\d{2}),\s*(\d{1,2}),\s*1\),\s*(-?\d+(?:\.\d+)?)\]',raw)
 if observations:
  return [{'key':'inflation','period':f'{year}-{int(month)+1:02d}-01','title':'Headline inflation','value':float(value),'unit':'% year on year','basis':'PSA headline CPI inflation, 2018 base, official BSP chart data'} for year,month,value in observations if int(month)<12 and -20<float(value)<100]
 s=soup(content);result=[]
 for a in s.select('a[href]'):
  label=clean(a.get_text(' ',strip=True));m=re.search(r'(January|February|March|April|May|June|July|August|September|October|November|December) inflation.*?(\d+(?:\.\d+)?) percent',label,re.I)
  if m:
   parent=clean(a.parent.get_text(' ',strip=True));year=re.search(r'20\d{2}',parent)
   if not year:continue
   period=f'{year[0]}-{datetime.strptime(m[1],"%B").month:02d}-01'
   result.append({'key':'inflation','period':period,'title':'Headline inflation','value':float(m[2]),'unit':'% year on year','basis':'PSA headline CPI inflation, 2018 base, reported by BSP','release_url':urljoin(BSP,a['href'])})
 if not result:raise ValueError('Dated inflation releases not found')
 return result

def parse_labor(content):
 rows=xlsx_rows(content,'sheet3.xml')
 header=next((r for r in rows if sum(str(v).strip() in ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'] for v in r.values())>10),None)
 yearrow=next((r for r in rows if sum(bool(re.fullmatch(r'20\d{2}',str(v))) for v in r.values())>=4),None)
 row=next((r for r in rows if any('Unemployment Rate (%)' in str(v) for v in r.values())),None)
 if not header or not yearrow or not row:raise ValueError('Labor headers changed')
 def colnum(c):
  n=0
  for ch in c:n=n*26+ord(ch)-64
  return n
 current=None;result=[]
 for col in sorted(set(header)|set(yearrow),key=colnum):
  if re.fullmatch(r'20\d{2}',str(yearrow.get(col,''))):current=str(yearrow[col])
  month=header.get(col,'').strip()
  if current and month in ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']:
   value=number(row.get(col));period=f'{current}-{datetime.strptime(month,"%b").month:02d}-01'
   if value is not None and period<=NOW().date().isoformat():result.append({'key':'unemployment','title':'Unemployment rate','period':period,'value':round(value,2),'unit':'% of labor force','basis':'PSA Labor Force Survey republished by BSP; provisional/revised figures may change.'})
 if not result:raise ValueError('Labor layout requires review')
 return result

def parse_budget(content,year,stage):
 txt=clean(' '.join(p.extract_text() for p in PdfReader(io.BytesIO(content)).pages[:8]))
 pattern=r'(?:proposed\s+)?(?:Php|PHP|P|₱)\s*(\d+(?:\.\d+)?)\s*(?:trillion|T)\s+(?:FY\s+)?'+str(year)+r'\s+National Budget'
 m=re.search(pattern,txt,re.I)
 if not m or str(year) not in txt:raise ValueError('Budget total/year not found')
 result=[{'key':f'{year}-{stage}-total','title':f'{year} national budget','period':str(year),'fiscal_year':year,'stage':stage,'value':float(m[1])*1e12,'unit':'PHP','evidence':txt[max(0,m.start()-60):m.end()+80],'basis':'National total from DBM budget document. Approval is separate from actual expenditure.'}]
 if stage=='enacted':
  for name,amount,unit in re.findall(r'(Education|Public Works|Health|Defense|Interior and Local Government|Agriculture|Social Welfare|Transportation|Labor and Employment|Judiciary)\s+Php\s+([\d.]+)\s+([BT])',txt):
   result.append({'key':f'{year}-{stage}-'+name.lower().replace(' ','-'),'title':name,'period':str(year),'fiscal_year':year,'stage':stage,'value':float(amount)*(1e12 if unit=='T' else 1e9),'unit':'PHP','basis':'DBM priority-sector presentation; categories are not exhaustive and are not a complete spending decomposition.'})
 return result

def run(output,cache,mode,skip_oil_monitor=False,direct_news=False):
 if direct_news:
  if mode!='news':raise ValueError('Direct publisher recovery requires news mode')
  # Use a clean cache for this pass only. Do not erase normal validators or paid-provider cooldowns.
  with TemporaryDirectory(prefix='pesolens-news-') as fresh:
   return _run(output,Path(fresh),mode,skip_oil_monitor,True)
 return _run(output,cache,mode,skip_oil_monitor,False)

def _run(output,cache,mode,skip_oil_monitor,direct_news):
 f=Fetcher(cache/'context' if mode=='context' else cache,default_ttl=79200 if mode in ('daily','fx','fuel') else None);records=[];output.parent.mkdir(parents=True,exist_ok=True)
 if direct_news:
  f.crawler.enabled=False
  f.fallback.enabled=False
 def ingest(name,url,kind,parser,daily=False):
  try:
   content=f.get(name,url,daily)
   try:rows=parser(content)
   except (ValueError,StopIteration):
    if not f.crawler.enabled or not html_source(url):raise
    rows=parser(f.render(name,url,daily))
   for row in rows:records.append({'kind':kind,'source_name':name,'source_url':url,**row})
  except Exception as e:f.invalid(name,e)
 def oil_monitor():
  try:
   listing='https://doe.gov.ph/data-and-prices/liquid-fuels/oil-monitor';s=soup(f.get('DOE oil-monitor index',listing));urls=[]
   for a in s.select('a[href]'):
    url=urljoin(listing,a['href'])
    if '.pdf' in url.lower() and 'oil' in url.lower() and url not in urls:urls.append(url)
   for url in urls[:3]:ingest('DOE '+urlparse(url).path.rsplit('/',1)[-1],url,'fuel',parse_fuel)
   if not urls:raise ValueError('No oil reports discovered')
  except Exception as e:f.invalid('DOE oil-monitor index',e)
 if mode=='fuel':oil_monitor()
 elif mode=='fx':ingest('BSP reference exchange rates',FX,'fx',parse_fx,True)
 elif mode=='news':
  from expansion import collect_news
  collect_news(f,records)
  if not direct_news:ingest('BSP inflation',BSP+'/Statistics/Prices/tab34_inf_2018.aspx','economy',parse_inflation,True)
 elif mode=='crypto':
  from crypto import collect_crypto
  collect_crypto(f,records)
 elif mode=='context':
  from section_context import collect_context
  collect_context(f,records)
 else:
  for args in [
   ('GoTyme transfers','https://www.gotyme.com.ph/move-money','bank_transfer',parse_gotyme_transfer),
   ('GoTyme savings','https://www.gotyme.com.ph/save-and-invest','bank_savings',parse_gotyme_savings),
   ('MariBank transfers','https://www.maribank.ph/product/transfers','bank_transfer',parse_mari_transfer),
   ('MariBank savings','https://www.maribank.ph/product/savings','bank_savings',parse_mari_savings),
   ('OwnBank savings','https://www.ownbank.com/','bank_savings',parse_own),
   ('BSP inflation',BSP+'/Statistics/Prices/tab34_inf_2018.aspx','economy',parse_inflation,True),
   ('BSP GDP (PSA)',BSP+'/Statistics/Real%20Sector%20Accounts/tab31_gio.aspx','economy',parse_gdp),
   ('BSP labor (PSA)',BSP+'/Statistics/OtherRealSectorAccounts/labor.xlsx','economy',parse_labor),
  ]:ingest(*args)
  # Bounded discovery follows the DBM budget catalog into the latest fiscal-year documents.
  catalog='https://www.dbm.gov.ph/index.php/budget'
  try:
   s=BeautifulSoup(f.get('DBM budget documents',catalog).decode('utf-8'),'lxml')
   links=[(clean(a.get_text(' ',strip=True)),urljoin(catalog,a['href'])) for a in s.select('a[href]')]
   proposals=[(int(m[0]),url) for label,url in links if "President's Budget Message" in label for m in [re.findall(r'20\d{2}',label)] if m]
   enacted=[(int(m[0]),url) for label,url in links if 'General Appropriations Act (GAA) FY' in label and 'Veto' not in label for m in [re.findall(r'20\d{2}',label)] if m]
   if proposals:
    year,page=max(proposals);name=f'DBM proposal page {year}';p=soup(f.get(name,page))
    pdf=next(urljoin(page,a['href']) for a in p.select('a[href]') if '.pdf' in a['href'].lower() and 'budget' in a.get_text().lower())
    ingest(f'DBM proposed {year}',pdf,'budget',lambda b:parse_budget(b,year,'proposal'))
   if enacted:
    year,_=max(enacted);people=next(url for label,url in links if label==f"{year} People's Budget")
    p=BeautifulSoup(f.get(f'DBM people budget {year}',people).decode('utf-8'),'lxml')
    briefer=next(urljoin(people,a['href']) for a in p.select('a[href]') if 'budget-at-a-glance-enacted-english' in a['href'].lower())
    p=soup(f.get(f'DBM enacted briefer page {year}',briefer))
    pdf=next(urljoin(briefer,a['href']) for a in p.select('a[href]') if '.pdf' in a['href'].lower() and 'budget' in a.get_text().lower())
    ingest(f'DBM enacted {year}',pdf,'budget',lambda b:parse_budget(b,year,'enacted'))
  except Exception as e:f.invalid('DBM budget documents',e)
  if not skip_oil_monitor:oil_monitor()
  for name,url,pattern in [
   ('DOE energy news','https://doe.gov.ph/news-and-events/press-releases',r'fuel|rollback|LPG|oil'),
   ('PNA business','https://www.pna.gov.ph/news/business',r'.'),
   ('PNA national budget','https://www.pna.gov.ph/news/national',r'budget|appropriation|senate'),
   ('DBM Senate budget updates','https://www.dbm.gov.ph/index.php/component/finder/search?q=senate%20budget',r'senate|budget'),
   ('DBM budget documents','https://www.dbm.gov.ph/index.php/budget',r'202[6-9].*(?:Budget|Expenditure|Appropriation)|(?:Budget|Expenditure|Appropriation).*202[6-9]'),
  ]:
   try:
    raw=f.get(name,url);s=BeautifulSoup(raw.decode('utf-8'),'lxml') if 'documents' in name else soup(raw);seen=set();limit=12 if 'documents' in name else 6
    for a in s.select('a[href]'):
     label=clean(a.get_text(' ',strip=True));link=urljoin(url,a['href'])
     if len(label)<18 or not re.search(pattern,label,re.I) or link in seen:continue
     if urlparse(link).hostname not in HOSTS:continue
     if 'PNA' in name and '/article/' not in link:continue
     if 'DOE' in name and ('/news-and-events/' in link or 'subsidy-program' in link):continue
     if 'DOE' in name and '/data-and-prices/' in link:continue
     if 'DBM' in name and 'documents' not in name and '/management-2/' not in link:continue
     seen.add(link);container=a.find_parent(['article','li']) or a.parent.parent
     timestamp=container.find('time');datevalue=timestamp.get('datetime') if timestamp else None
     if 'documents' not in name:
      try:
       article=BeautifulSoup(f.get(name+' article '+str(len(seen)),link).decode('utf-8'),'lxml')
       dateel=article.select_one('meta[property="article:published_time"],meta[name="date"],time[datetime]')
       if dateel:datevalue=dateel.get('content') or dateel.get('datetime')
       if not datevalue:
        for node in article.select('script[type="application/ld+json"]'):
         date_match=re.search(r'"datePublished"\s*:\s*"([^"]+)"',node.get_text())
         if date_match:datevalue=date_match[1];break
      except Exception:pass
     records.append({'kind':'document' if 'documents' in name else 'news','key':hashlib.sha256(link.encode()).hexdigest(),'title':label,'source_url':link,'source_name':name,'period':datevalue,'published_at':datevalue,'category':'budget' if 'budget' in name.lower() else ('fuel' if 'DOE' in name else 'economy'),'basis':'Source headline; follow original for full context. Forecasts are not implemented price changes.'})
     if len(seen)>=limit:break
   except Exception as e:f.invalid(name,e)
  for name,url in [('Senate budget releases','https://www.senate.gov.ph/rss.asp'),('Maya savings','https://www.mayabank.ph/savings/')]:
   try:f.get(name,url)
   except Exception:pass
  from expansion import collect_weekly
  collect_weekly(f,records)
 report={'mode':mode,'checked_at':NOW().isoformat(),'records':records,'checks':f.checks,'crawl4ai':{'requests':f.crawler.requests,'credits':f.crawler.credits},'llm_calls':0,'llm_policy':'Deterministic parsers publish verified values. LLM wage proposals use a separate changed-document review queue.'}
 report['llamaparse']={'requests':f.fallback.requests,'tier':'fast','purpose':'attributed publisher and official section links; never calculator values'}
 f.client.close();f.crawler.close();f.fallback.close()
 output.write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8');print(json.dumps({'records':len(records),'checks':len(f.checks),'issues':sum(r['status']!='ok' for r in f.checks),'output':str(output)}));return report

if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--mode',choices=['weekly','daily','fx','news','crypto','context','fuel'],required=True);p.add_argument('--skip-oil-monitor',action='store_true');p.add_argument('--output',type=Path,required=True);p.add_argument('--cache',type=Path,required=True)
 p.add_argument('--direct-news',action='store_true',help='Retry publishers without cached responses or metered services')
 a=p.parse_args()
 if a.direct_news and a.mode!='news':p.error('--direct-news requires --mode news')
 run(a.output,a.cache,a.mode,a.skip_oil_monitor,a.direct_news)
