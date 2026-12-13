from research_sources import *
import csv
from pypdf import PdfReader
from datetime import datetime
from dateutil.parser import parse
REGIONS=['NCR','CAR','I','II','III','IV','IV-A','IV-B','V','VI','VII','VIII','IX','X','XI','XII','CMR','CARAGA','ARMM','BARMM']
def export_csv(name,rows):
 if not rows:return
 with (OUT/(name+'.csv')).open('w',encoding='utf-8-sig',newline='') as f:
  w=csv.DictWriter(f,fieldnames=list(rows[0]));w.writeheader();w.writerows(rows)
def wage_history():
 rows=[];region='';order='';issued='';pending=[]
 for pn,page in enumerate(PdfReader(RAW/'wage_history.pdf').pages,1):
  lines=page.extract_text(extraction_mode='layout').splitlines()
  hdr=next(x for x in lines if 'BASIC WAGE' in x and 'TOTAL' in x)
  rh=next(x for x in lines if 'RA/WO' in x)
  # Centred headings are narrower than ranges; boundaries are midpoints between column centres.
  basic=hdr.index('BASIC WAGE');allow=hdr.index('ALLOWANCE');total=hdr.index('TOTAL')
  bstart=(rh.index('EFFECTIVITY DATE')+len('EFFECTIVITY DATE')+basic)//2
  astart=(basic+10+allow)//2;tstart=(allow+9+total)//2
  issued_pattern=r'\b\d{1,2}-[A-Za-z]{3}-\d{2,4}\b'
  date_pattern=r'(?i)\b(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\.?\s*\d'
  estart=min(m.start() for line in lines for m in re.finditer(date_pattern,line[:bstart]) if m.start()>35)
  ostart=min(m.start() for line in lines for m in re.finditer(r'\b(?:WO|RA 6727)\b',line[:40]))
  istart=min((m.start() for line in lines for m in re.finditer(issued_pattern,line[:estart])),default=ostart+15)
  for ln,line in enumerate(lines,1):
   if line.startswith('SOURCE:'):break
   if len(line)<tstart:continue
   tail=line[tstart:].strip()
   if not re.fullmatch(r'[0-9.,\s*–-]+',tail) or not re.search(r'\d',tail):continue
   left=line[:ostart].replace('*','').strip()
   if left in REGIONS:region=left
   ocell=line[ostart:istart].strip()
   if re.search(r'WO|RA 6727',ocell):order=ocell;issued=line[istart:estart].strip()
   ed=line[estart:bstart].strip()
   flags=[]
   previous=lines[ln-2] if ln>1 else ''
   if 'Jan. 1, 1991 -' in previous:
    ed='Jan. 1, 1991 - March 31, 1991';flags.append('effective date interval; review original order')
   if '6 months after effectivity' in previous:ed='6 months after effectivity; '+ed
   if not ed or 'Subject' in ed or 'pending' in ed:flags.append('effective date unresolved; exclude from time-series selection')
   if pending:ed=' '.join(pending+[ed]);pending=[]
   iso=None
   if not flags:
    clean=re.sub(r'(?i)(Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\.',r'\1 ',ed).replace('Jan  1/2014','Jan 1 2014').replace('Jan 1/2014','Jan 1 2014')
    if 'Dec. 30, 2022' in ed:clean='Dec 30 2022'
    if not re.search(r'[A-Za-z]',clean):flags.append('date requires review')
    try:iso=parse(clean,fuzzy=False,default=datetime(1900,1,1)).date().isoformat() if not flags else None
    except Exception:flags.append('date requires review')
   nums=[float(x.replace(',','')) for x in re.findall(r'\d[\d,]*(?:\.\d+)?',tail)]
   rows.append(dict(id=f'NWPC-H-{pn:02d}-{ln:03d}',region_source=region,order_source=order,issued_source=issued,effective_source=ed,effective_date=iso,basic_source=line[bstart:astart].strip(),allowance_source=line[astart:tstart].strip(),total_source=tail,total_min=min(nums),total_max=max(nums),scope='Non-agriculture range; not an individual worker category',review='; '.join(flags) or 'Parsed summary; verify category in original order',source_page=pn,source_url='https://nwpc.dole.gov.ph/wp-content/uploads/2026/11/2-Summary-of-DMWR-per-Wage-Order-by-Region_Non-Agriculture-1989-to-Nov_6_2026.pdf',raw_line=line.strip()))
 export_csv('wage_history',rows)
 print('wage rows',len(rows),'regions',sorted(set(r['region_source'] for r in rows)),'date unresolved',sum(r['effective_date'] is None for r in rows))
 return rows
API='https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/'
def px(name,path,selection):
 meta=json.loads((RAW/(name+'_metadata.json')).read_text())
 q={'query':[{'code':v['code'],'selection':{'filter':'item','values':selection(v)}} for v in meta['variables']], 'response':{'format':'json'}}
 (RAW/(name+'_query.json')).write_text(json.dumps(q,indent=2))
 req=urllib.request.Request(API+path,data=json.dumps(q).encode(),headers={'Content-Type':'application/json','User-Agent':'SahodCheck research/0.1'})
 with urllib.request.urlopen(req,timeout=60) as response:data=response.read()
 (RAW/(name+'_response.json')).write_bytes(data)
 d=json.loads(data);print(name,'response',len(data),str(d)[:650])
 maps={v['code']:dict(zip(v['values'],v['valueTexts'])) for v in meta['variables']}
 rows=[]
 for obs in d['data']:
  row={col['code']:maps.get(col['code'],{}).get(key,key) for col,key in zip([c for c in d['columns'] if c['type'] in ['d','t']],obs['key'])}
  row['value_source']=obs['values'][0]
  try:row['value']=float(obs['values'][0])
  except:row['value']=None
  row['source_url']=API+path;rows.append(row)
 export_csv(name,rows);return rows
if __name__=='__main__':
 hist=wage_history()
 cpi=px('cpi','2M/PI/CPI/2018NEW/0012M4ACP22.px',lambda v: [val for val,txt in zip(v['values'],v['valueTexts']) if txt=='PHILIPPINES' or (txt.startswith('..') and not txt.startswith('....'))] if v['code']=='Geolocation' else ['0','2'] if v['code']=='Commodity Description' else v['values'] if v['code']=='Year' else v['values'][:12])
 poverty=px('poverty','1F/FY/0011F3DF010.px',lambda v:['0'] if v['code']=='Threshold/Incidence/Measures of Precision' else v['values'])
 food=px('food','1F/FY/0051F3DF030.px',lambda v:['0'] if v['code']=='Threshold/Incidence/Measures of Precision' else v['values'])
 (OUT/'dataset.json').write_text(json.dumps({'history':hist,'cpi':cpi,'poverty':poverty,'food':food},ensure_ascii=False,indent=2),encoding='utf8')
