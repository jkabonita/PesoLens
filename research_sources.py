from pathlib import Path
import urllib.request, re, html, json
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
ROOT = Path(__file__).parent
OUT = ROOT / 'outputs' / 'sahodcheck-2026-12-12'
RAW = OUT / 'sources'
RAW.mkdir(parents=True, exist_ok=True)
class Links(HTMLParser):
    def __init__(self): super().__init__(); self.links=[]
    def handle_starttag(self, tag, attrs):
        if tag=='a':
            d=dict(attrs)
            if d.get('href'): self.links.append(d['href'])
def fetch(url, name):
    req=urllib.request.Request(url, headers={'User-Agent':'SahodCheck research/0.1 (public data compilation)'})
    with urllib.request.urlopen(req, timeout=45) as r: data=r.read()
    (RAW/name).write_bytes(data)
    return data
if __name__=='__main__':
    urls=['https://nwpc.dole.gov.ph/?page_id='+str(x) for x in [2394,2439,2488,2495,2500,2504,2512]]
    urls+=['https://nwpc.dole.gov.ph/'+x+'/' for x in ['region-i','region-nir']]
    def run(url):
        name=re.sub('[^a-zA-Z0-9]','_',url)+'.html'
        try:
            s=fetch(url,name).decode();p=Links();p.feed(s)
            links=[x for x in dict.fromkeys(p.links) if 'uploads' in x]
            return {'url':url,'links':links}
        except Exception as e:return {'url':url,'error':str(e)}
    for r in ThreadPoolExecutor(max_workers=5).map(run,urls):print(json.dumps(r))
