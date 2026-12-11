from compile_data import *
from catalog_orders import regions
from hashlib import sha256
D=json.loads((OUT/'dataset.json').read_text(encoding='utf8'));D['history']=wage_history()
D['retail']=px('retail','2M/2018NEW/0042M4ARN01.px',lambda v:[val for val,txt in zip(v['values'],v['valueTexts']) if txt=='Philippines' or (txt.startswith('..') and not txt.startswith('....'))] if v['code']=='Geolocation' else ['0','1'] if v['code']=='Commodity' else v['values'] if v['code']=='Year' else v['values'][:12])
D['catalog']=json.loads((OUT/'catalog.json').read_text(encoding='utf8'))
# Explicit category transcription from NWPC regional rate tables, checked against summary PDFs.
R=[]
def add(reg,order,date,cat,lo,hi=None,note='',urlreg=None):
 R.append(dict(region=reg,wage_order=order,effective_date=date,category=cat,daily_min_php=lo,daily_max_php=lo if hi is None else hi,currency='PHP',unit='per normal working day',as_of='2026-12-12',status='Scheduled' if date>'2026-12-12' else 'Effective at compilation date',note=note,source_url='https://nwpc.dole.gov.ph/'+regions[urlreg or reg]+'/'))
add('NCR','NCR-28','2026-09-26','Non-agriculture general',755,note='NCR-27 litigation is recorded separately in the source matrix.')
add('NCR','NCR-28','2026-09-26','Agriculture; retail/service <=15 workers; manufacturing <10 workers',718)
add('CAR','CAR-24','2025-12-30','All sectors',505)
for cat,rate in [('Non-agriculture >=10 employees',505),('Non-agriculture <10 employees; agriculture',480)]:add('I','RB1-24','2025-11-19',cat,rate)
for date,cat,rate in [('2026-12-14','Non-agriculture >=10 employees',545),('2026-12-14','Non-agriculture <10 employees; agriculture',505),('2027-05-20','Non-agriculture <10 employees; agriculture',515)]:add('I','I (ILOCOS REGION)-25',date,cat,rate)
add('II','RTWPB 2-24','2025-11-05','All sectors',500)
for date,city,other in [('2026-12-16',530,520),('2027-05-01',540,530)]:
 add('II','RTWPB II (CAGAYAN VALLEY)-25',date,'All sectors: Tuguegarao, Cauayan, Ilagan, Santiago cities',city)
 add('II','RTWPB II (CAGAYAN VALLEY)-25',date,'All sectors: other municipalities',other)
for cat,rate in [('Non-agriculture: six provinces excluding Aurora',600),('Agriculture: six provinces excluding Aurora',570),('Retail/service: six provinces excluding Aurora',590),('Non-agriculture: Aurora',560),('Agriculture: Aurora',545),('Retail/service: Aurora',515)]:add('III','RBIII-26','2026-04-16',cat,rate)
add('IV-A','IVA-23','2026-10-26','Non-agriculture; varies by locality/class',550,645,note='Range only: resolve municipality and worker category from original order.')
add('IV-A','IVA-23','2026-10-26','Agriculture; retail/service <=10 workers',550)
add('IV-B','MIMAROPA-13','2026-01-01','All sectors',455)
add('V','RBV-23','2026-12-01','All sectors; second tranche',480)
for reg in ['VI','NIR']:
 for cat,rate in [('Non-agriculture >10 workers',590),('Non-agriculture <=10 workers',565),('Agriculture',565)]:add(reg,'VI (WESTERN VISAYAS)-30','2026-11-20',cat+(': Negros Occidental/Bacolod' if reg=='NIR' else ''),rate,note='NIR provincial coverage under Region VI order.' if reg=='NIR' else '',urlreg='VI')
for cat,rate in [('Class A: Expanded Metro Cebu',582),('Class B: all other covered areas',542)]:add('VII','ROVII-27','2026-10-14',cat,rate)
add('NIR','ROVII-27','2026-10-14','All sectors: Negros Oriental and Siquijor; Class B',542,note='NIR provincial coverage under Region VII order.',urlreg='VII')
for cat,rate in [('Non-agriculture; retail/service >10 workers',470),('Agriculture; retail/service 1-10 workers; cottage/handicraft',440)]:add('VIII','RB VIII-25','2026-06-01',cat,rate)
for cat,rate in [('Non-agriculture; retail/service >=10 workers',464),('Agriculture; retail/service 1-9 workers',451)]:add('IX','RIX-24','2026-06-01',cat,rate,note='Do not infer Sulu private-sector coverage solely from regional reassignment; verify applicable issuance.')
for cat,rate in [('Wage category I: covered named cities/municipalities',500),('Wage category II: other areas; retail/service <=10 workers',485)]:add('X','RX-24','2026-05-01',cat,rate)
for cat,rate in [('Non-agriculture',540),('Agriculture',525)]:add('XI','RB XI-24','2026-09-01',cat,rate)
for date,non,ag in [('2026-11-22',476,459),('2027-01-01',501,484)]:
 add('XII','XII (SOCCSKSARGEN)-26',date,'Non-agriculture; retail/service',non)
 add('XII','XII (SOCCSKSARGEN)-26',date,'Agriculture',ag)
add('CARAGA','RXIII-20','2026-05-01','All sectors',475)
for cat,rate in [('Non-agriculture: Cotabato, Lamitan, Marawi cities',461),('Agriculture: Cotabato, Lamitan, Marawi cities',436),('Non-agriculture: other covered areas',436),('Agriculture: other covered areas',426)]:add('BARMM','BARMM-05','2026-12-01',cat,rate,note='Coverage per original order; do not automatically extend to Sulu.')
D['rates']=R;export_csv('regional_rates',R)
D['coverage']=[dict(region=r,regional_page='https://nwpc.dole.gov.ph/'+p+'/',catalog_links=sum(x['region']==r for x in D['catalog']),current_category_rows=sum(x['region']==r for x in R),history_rows=sum(x['region_source']==r for x in D['history']),note='Separate coverage: Negros Occidental/Bacolod under VI; Negros Oriental/Siquijor under VII. No independent NIR order found.' if r=='NIR' else 'History range is non-agriculture only; detailed agricultural history requires original-order review.') for r,p in regions.items()]
D['sources']=[dict(name=p.name,sha256=sha256(p.read_bytes()).hexdigest(),bytes=p.stat().st_size,retrieved_date='2026-12-12') for p in RAW.iterdir() if p.suffix in ['.pdf','.json']]
# Keep missing observations with their original symbols; drop only not-yet-observed December 2026 rows from displayed numeric series.
for name in ['cpi','retail']:
 for row in D[name]:row['period_date']=f"{row['Year']}-{(list(['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']).index(row['Period'][:3])+1):02d}-01"
(OUT/'dataset.json').write_text(json.dumps(D,ensure_ascii=False,indent=2),encoding='utf8')
export_csv('regional_coverage',D['coverage'])
print(json.dumps({k:len(v) for k,v in D.items()}))
print('missing history',[(r['id'],r['effective_source']) for r in D['history'] if not r['effective_date']])
