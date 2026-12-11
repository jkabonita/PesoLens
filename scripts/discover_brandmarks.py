"""Discover public official-site logos once; retain URLs and attribution, never copy seals."""
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urljoin, urlparse
import json
import httpx
from bs4 import BeautifulSoup

ROOT=Path(__file__).resolve().parents[1]
CURATED_URLS={
    'SSS':'https://www.sss.gov.ph/wp-content/uploads/2024/09/sss-logo-header-2.png',
    'CIMB':'https://www.cimbbank.com.ph/content/dam/cimbph/images/global/CIMB-logo-footer-without-background.svg',
}
SITES=[('BSP','BSP','www.bsp.gov.ph'),('DBM','DBM','www.dbm.gov.ph'),('DOE','DOE','doe.gov.ph'),('BIR','BIR','www.bir.gov.ph'),('SSS','SSS','www.sss.gov.ph'),('Bank of the Philippine Islands','BPI','www.bpi.com.ph'),('BDO Unibank','BDO','www.bdo.com.ph'),('Metropolitan Bank','Metrobank','www.metrobank.com.ph'),('Union Bank','UnionBank','www.unionbankph.com'),('Land Bank','LANDBANK','www.landbank.com'),('Rizal Commercial','RCBC','www.rcbc.com'),('Security Bank','Security Bank','www.securitybank.com'),('Philippine National','PNB','www.pnb.com.ph'),('East West','EastWest','www.eastwestbanker.com'),('GoTyme','GoTyme','www.gotyme.com.ph'),('MariBank','MariBank','www.maribank.ph'),('Maya','Maya','www.maya.ph'),('CIMB','CIMB','www.cimbbank.com.ph'),('Tonik','Tonik','tonikbank.com'),('Own','OwnBank','www.ownbank.com'),('Netbank','Netbank','www.netbank.ph'),('G-Xchange','GCash','gcash.com'),('GMA','GMA News','www.gmanetwork.com/news'),('Philstar','Philstar','www.philstar.com'),('BusinessWorld','BusinessWorld','bworldonline.com')]

def discover(row):
    match,name,host=row;url='https://'+host+'/'
    if name=='OwnBank':match='OwnBank'
    try:
        with httpx.Client(timeout=15,follow_redirects=True,max_redirects=3) as client:response=client.get(url)
        if response.status_code!=200:return {'name':name,'status':response.status_code}
        soup=BeautifulSoup(response.content,'lxml')
        images=[n for n in soup.select('img[src]') if 'logo' in str(n.get('alt','')).lower() or 'logo' in str(n.get('class','')).lower()]
        icon=soup.select_one('link[rel="icon"],link[rel="shortcut icon"],link[rel="apple-touch-icon"]')
        src=CURATED_URLS.get(name) or (images[0]['src'] if images else icon.get('href') if icon else None)
        if not src:return {'name':name,'status':'no logo exposed'}
        src=urljoin(str(response.url),src)
        if urlparse(src).scheme!='https':return {'name':name,'status':'non-HTTPS logo'}
        return {'match':match,'name':name,'url':src,'source_url':url,'checked_on':'2026-12-12'}
    except Exception as error:return {'name':name,'status':type(error).__name__}

if __name__=='__main__':
    results=list(ThreadPoolExecutor(max_workers=3).map(discover,SITES))
    path=ROOT/'apps/laravel/resources/data/brandmarks.json';path.parent.mkdir(exist_ok=True)
    path.write_text(json.dumps([r for r in results if 'url' in r],indent=2),encoding='utf-8')
    print(json.dumps([{'name':r['name'],'status':r.get('status','logo URL found')} for r in results]))
