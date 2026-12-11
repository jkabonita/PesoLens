from research_sources import *
from urllib.parse import urljoin
from pypdf import PdfReader
regions={'NCR':'ncr','CAR':'car','I':'region-i','II':'region-ii','III':'region-iii','IV-A':'region-iva','IV-B':'region-ivb','V':'region-v','VI':'region-vi','NIR':'region-nir','VII':'region-vii','VIII':'region-viii','IX':'region-ix','X':'region-x','XI':'region-xi','XII':'region-xii','CARAGA':'region-xiii','BARMM':'barmm'}
class Text(HTMLParser):
 def __init__(self):super().__init__();self.parts=[];self.skip=0
 def handle_starttag(self,t,a):
  if t in ['script','style']:self.skip+=1
 def handle_endtag(self,t):
  if t in ['script','style']:self.skip=max(0,self.skip-1)
 def handle_data(self,s):
  if not self.skip and s.strip():self.parts.append(s.strip())
def run(item):
 region,path=item;url='https://nwpc.dole.gov.ph/'+path+'/'
 try:
  s=fetch(url,'region_'+region+'.html').decode();p=Links();p.feed(s);t=Text();t.feed(s)
  (RAW/('region_'+region+'_page.txt')).write_text('\n'.join(t.parts),encoding='utf8')
  links=list(dict.fromkeys(urljoin(url,l) for l in p.links if '.pdf' in l.lower() and 'uploads' in l))
  return [dict(region=region,source_page=url,pdf_url=l,document_kind='domestic monthly' if re.search(r'(?i)(?:DW|domestic|kasambahay)',l) else 'private sector or other; verify PDF',retrieved_date='2026-12-12') for l in links]
 except Exception as e:return [dict(region=region,source_page=url,pdf_url='',document_kind='fetch failed: '+str(e),retrieved_date='2026-12-12')]
if __name__=='__main__':
 rows=[]
 for chunk in ThreadPoolExecutor(max_workers=4).map(run,regions.items()):rows.extend(chunk)
 from compile_data import export_csv
 export_csv('order_catalog',rows)
 (OUT/'catalog.json').write_text(json.dumps(rows,ensure_ascii=False,indent=2),encoding='utf8')
 print('catalog',len(rows),'regional pages',len(regions))
 for region in ['NIR','VI','VII']:print(region,(RAW/('region_'+region+'_page.txt')).read_text(encoding='utf8')[3000:11000])
