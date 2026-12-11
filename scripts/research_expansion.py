"""Bounded primary-source inspection; results stay outside the public package."""
from pathlib import Path
import hashlib
import json
import httpx
from bs4 import BeautifulSoup

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT/'outputs/expansion-research'
OUT.mkdir(parents=True,exist_ok=True)
urls = {
 'external': "https://www.bsp.gov.ph/_api/web/lists/getbytitle('External%20Accounts')/items?$top=5000",
 'rrp': 'https://www.bsp.gov.ph/statistics/Financial%20System%20Accounts/BSPrates_rrp_data.aspx',
 'bir': 'https://bir-cms-ws.bir.gov.ph/api/pub/templates/192/datasets?per_page=3000',
 'sss': 'https://www.sss.gov.ph/wp-content/uploads/2024/12/Cir-2024-006-Employers-scaled.jpg',
 'philhealth': 'https://www.philhealth.gov.ph/advisories/2025/PA2025-0002.pdf',
}
with httpx.Client(timeout=15) as client:
 for key,url in urls.items():
  path=OUT/(key+'-watch.bin')
  if not path.exists():
   response=client.get(url,headers={'Accept':'application/json;odata=nometadata','client-website-id':'2','Origin':'https://www.bir.gov.ph'})
   response.raise_for_status()
   path.write_bytes(response.content)
  content=path.read_bytes()
  if key=='external':
   data=json.loads(content)
   print(json.dumps([r for r in data.get('value',[]) if any('reserv' in str(v).lower() or 'gir' in str(v).lower() for v in r.values())],ensure_ascii=True)[:20000])
  elif key=='rrp':
   s=BeautifulSoup(content,'lxml')
   print([r.get_text(' | ',strip=True) for r in s.select('tr')[:6]])
  else:print(key,hashlib.sha256(content).hexdigest(),len(content))
