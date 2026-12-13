import io,json,hashlib
from pathlib import Path
from pypdf import PdfReader
from bs4 import BeautifulSoup
import httpx
out=Path('outputs/pesolens-research')
for p in out.glob('*.raw'):
 if p.read_bytes().startswith(b'%PDF'):
  txt='\n'.join(page.extract_text() for page in PdfReader(p).pages[:12]);p.with_suffix('.txt').write_text(txt,encoding='utf-8');print(p.name,txt[:10500].encode('ascii','backslashreplace').decode())
for name in ['Prices','Other Real Sector Accounts','Real Sector Accounts']:
 url="https://www.bsp.gov.ph/_api/web/lists/getbytitle('"+name+"')/items?$top=100&$expand=AttachmentFiles"
 try:
  r=httpx.get(url,headers={'Accept':'application/json;odata=nometadata'},timeout=25);r.raise_for_status();p=out/('bsp_'+name.replace(' ','_')+'.json');p.write_text(r.text,encoding='utf-8');print(name,json.dumps(r.json())[:12000])
 except Exception as e: print(name,str(e))
