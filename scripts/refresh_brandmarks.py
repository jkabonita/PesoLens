"""Cache verified official-site identity images locally, at most once per seven days.

The BSP directory supplies bank websites. No logo aggregator, tracking image or
invented bank mark is used. Failed sites keep any previous verified image.
"""
import argparse
import hashlib
import io
import ipaddress
import json
import re
import socket
import sqlite3
import unicodedata
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone
from pathlib import Path
from urllib.parse import urljoin, urlparse
from xml.etree import ElementTree as ET

import httpx
from bs4 import BeautifulSoup
from PIL import Image

ROOT=Path(__file__).resolve().parents[1]
CATALOG=ROOT/'apps/laravel/resources/data/brandmarks.json'
REPORT=ROOT/'apps/laravel/resources/data/brandmark-health.json'
ASSETS=ROOT/'apps/laravel/public/assets/institutions'
SNAPSHOT=ROOT/'outputs/pesolens-2026-12-12/money-data.json'
NEWS=ROOT/'services/ingestion/news_sources.json'
CURATED={
 'BDO':('https://www.bdo.com.ph/',['BDO Unibank, Inc.']),
 'BPI':('https://www.bpi.com.ph/',['Bank of the Philippine Islands']),
 'UnionBank':('https://www.unionbankph.com/',['Union Bank of the Philippines']),
 'LANDBANK':('https://www.landbank.com/',['Land Bank of the Philippines']),
 'Security Bank':('https://www.securitybank.com/',['Security Bank Corporation']),
 'PNB':('https://www.pnb.com.ph/',['Philippine National Bank']),
 'GCash':('https://gcash.com/',['G-Xchange, Incorporated (GXI)']),
 'Coins.ph':('https://coins.ph/',['DCPAY Philippines, Incorporated']),
 'Maya':('https://www.maya.ph/',['Maya Bank, Inc.','Maya Philippines, Incorporated','Maya savings']),
 'GoTyme':('https://www.gotyme.com.ph/',['GoTyme Bank Corporation','GoTyme Bank','GoTyme GoalSave']),
 'MariBank':('https://www.maribank.ph/',['MariBank Philippines Inc.','MariBank','MariBank Savings']),
 'OwnBank':('https://www.ownbank.com/',['Own Bank, The Rural Bank of Cavite City, Inc.','OwnBank Savings']),
 'Tonik':('https://tonikbank.com/',['Tonik Digital Bank, Inc.']),
 'Netbank':('https://www.netbank.ph/',['Netbank (A Rural Bank), Inc.']),
 'CIMB':('https://www.cimbbank.com.ph/',['CIMB Bank Philippines Inc.']),
 'ShopeePay':('https://shopeepay.com.ph/',['ShopeePay Philippines, Incorporated']),
 'GrabPay':('https://www.grab.com/ph/finance/pay/',['Gpay Network PH, Incorporated (Grabpay)']),
 'PalawanPay':('https://www.palawanpay.com/',['PPS-PEPP Financial Services Corporation (PalawanPay)']),
 'Bayad':('https://www.bayad.com/',['CIS Bayad Center, Incorporated']),
 'Wise':('https://wise.com/',['Wise Pilipinas Incorporated']),
 'Starpay':('https://www.starpay.ph/',['Starpay Corporation']),
 'PDAX':('https://pdax.ph/',['Philippine Digital Asset Exchange (PDAX), Inc.']),
 'PayMongo':('https://www.paymongo.com/',['PayMongo Payments Inc']),
 'OmniPay':('https://www.omnipay.asia/',['Omni Pay Incorporated']),
 'TraxionPay':('https://www.traxionpay.com/',['Traxion Pay Incorporated']),
 'USSC':('https://www.ussc.com.ph/',['USSC Money Services Incorporated']),
 'Metrobank':('https://www.metrobank.com.ph/',['Metropolitan Bank and Trust Company']),
 'RCBC':('https://www.rcbc.com/',['Rizal Commercial Banking Corporation']),
 'EastWest':('https://www.eastwestbanker.com/',['East West Banking Corporation']),
 'Chinabank':('https://www.chinabank.ph/',['China Banking Corporation']),
 'DBP':('https://www.dbp.ph/',['Development Bank of the Philippines']),
 'BanKo':('https://www.banko.com.ph/',['BPI Direct BanKO, Inc., A Savings Bank']),
 'J.P. Morgan':('https://www.jpmorgan.com/',['JP Morgan Chase Bank, N.A.']),
 'AllBank':('https://www.allbank.ph/',['AllBank (A Thrift Bank), Inc.']),
 'PSBank':('https://www.psbank.com.ph/',['Philippine Savings Bank']),
 'City Savings Bank':('https://www.citysavings.com.ph/',['City Savings Bank, Inc.']),
 'Maybank':('https://www.maybank.com.ph/',['Maybank Philippines, Incorporated','Maybank Philippines, Inc.']),
 'UNO Digital Bank':('https://www.uno.bank/',['UNObank, Inc.','UNO Digital Bank, Inc.']),
 'UnionDigital Bank':('https://uniondigitalbank.io/',['UnionDigital Bank Inc.']),
 'MUFG Bank':('https://www.bk.mufg.jp/global/',['MUFG Bank, Ltd.','MUFG Bank, Ltd. - Manila Branch']),
 'HSBC':('https://www.hsbc.com.ph/',['The Hongkong and Shanghai Banking Corporation Limited']),
 'CTBC Bank':('https://www.ctbcbank.com.ph/',['CTBC Bank (Philippines) Corp.','CTBC Bank (Philippines) Corporation']),
 'Sterling Bank of Asia':('https://www.sterlingbankasia.com/',['Sterling Bank of Asia, Inc. (A Savings Bank)']),
 'Philippine Business Bank':('https://www.pbb.com.ph/',['Philippine Business Bank, Inc., A Savings Bank']),
 'China Bank Savings':('https://www.cbs.com.ph/',['China Bank Savings, Inc.']),
 'OFBank':('https://www.ofbank.com.ph/',['Overseas Filipino Bank, Inc.','Overseas Filipino Bank, Inc., A Digital Bank of LANDBANK']),
 'Standard Chartered Bank':('https://www.sc.com/ph/',['Standard Chartered Bank']),
 'Cebuana Lhuillier Bank':('https://www.cebuanalhuillierbank.com/',['Cebuana Lhuillier Rural Bank, Inc.']),
 'CARD Bank':('https://www.cardbankph.com/',['Card Bank, Inc. (A Microfinance - Oriented Rural Bank)']),
 'Cantilan Bank':('https://www.cantilanbank.com/',['Cantilan Bank, Inc. (A Rural Bank)']),
 'WealthBank':('https://www.wealthbank.com.ph/',['Wealth Development Bank Corporation']),
 'Yuanta Savings Bank':('https://www.yuanta.com.ph/',['Yuanta Savings Bank Philippines, Inc.']),
 'UOB':('https://www.uobgroup.com/',['United Overseas Bank Limited, Manila Branch']),
 'Bank of China Manila':('https://www.bankofchina.com.ph/',['Bank of China (Hongkong) Limited-Manila Branch']),
}
REVIEWED_ASSETS={
 'BDO':'https://www.bdo.com.ph/content/dam/bdounibank/en-ph/global/logos/logo-BDO-transparent.svg',
 'UnionBank':'https://www.unionbankph.com/modules/unionbank/js/build/static/media/ubLogo.d104ba37.svg',
 'Security Bank':'https://www.securitybank.com/wp-content/themes/sb/img/sbc-logo-new.svg',
 'PSBank':'https://www.psbank.com.ph/media/1065/psbank-logo.png',
 'Netbank':'https://netbank.ph/wp-content/uploads/2024/08/Netbank-logo-1.svg',
 'China Bank Savings':'https://www.cbs.com.ph/assets/images/cbs_logo.png',
 'CTBC Bank':'https://www.ctbcbank.com.ph/images/logo.jpg',
 'Inquirer Business':'https://business.inquirer.net/inq2016/nav2022/images/inq2016.svg',
 'Cebuana Lhuillier Bank':'https://www.cebuanalhuillierbank.com/wp-content/themes/clrb/images/clrb-logo.png',
 'City Savings Bank':'https://www.citysavings.com.ph/assets/img/csb_logo.png',
 'UNO Digital Bank':'https://www.uno.bank/wp-content/uploads/2022/05/unobankweb2-01.png',
 'Department of Finance':'https://www.dof.gov.ph/wp-content/uploads/2024/04/DOF.png',
 'Philippine News Agency':'https://www.pna.gov.ph/_ipx/f_webp&q_75&s_80x80/images/logo.webp',
 'OFBank':'https://www.ofbank.com.ph/images/OFBank_newLogo_09012025.png',
 'LANDBANK':'https://www.landbank.com/assets/landbank-logo.png',
 'Bank of Commerce':'https://www.bankcom.com.ph/wp-content/uploads/2018/12/BOC-Logo-1.png',
 'Chinabank':'https://www.chinabank.ph/view-file/header/ATqwC37k19R1hWZ6Ch4cCH618sQEox-metaQ0JDX05FV19MT0dPX1dISVRFX2Nyb3BwZWQucG5n-.png',
 'DBP':'https://www.dbp.ph/wp-content/themes/dbptwentythree/img/dbp.logo.tagline.png',
 'DZRH':'https://www.dzrh.com.ph/dzrh-logo.svg',
 'Mindanao Times':'https://www.mindanaotimes.com.ph/wp-content/uploads/2025/07/mintimes-site.png',
}
REJECTED_URLS={
 'Wise':'gn_personal_', 'PayMongo':'logos%2Fclients', 'JP Morgan Chase Bank, N.A.':'fdic',
 'Philippine Veterans Bank':'facebook', 'Producers Savings Bank Corporation':'bancnet',
 'Citystate Savings Bank, Inc.':'ALCGC', 'Cooperative Bank of Quezon Province':'pesonet',
 'Mindanao Times':'soledad/images/.*logo.png|monsterinsights', 'BPI Direct BanKO, Inc., A Savings Bank':'bpi/main-navigation', 'BanKo':'bpi/main-navigation', 'DZRH':'rhtv-logo',
 'J.P. Morgan':'chase.com',
}
DARK_BACKGROUNDS={'BDO','Security Bank','Inquirer Business','China Bank Savings','Cebuana Lhuillier Bank','OFBank','Metrobank','RCBC','EastWest','CIMB','OwnBank','Philippine Bank of Communications','Bank of Commerce','Chinabank','Luzon Development Bank'}

def rejected(row):
    return row['name'] in REJECTED_URLS and bool(re.search(REJECTED_URLS[row['name']],row.get('remote_url',row.get('url','')),re.I))

def normalize(value):
    value=unicodedata.normalize('NFKD',value).encode('ascii','ignore').decode().lower().replace('&',' and ')
    value=re.sub(r'\b(?:incorporated|corporation|company|limited|inc|corp|ltd|co|the)\b',' ',value)
    return re.sub('[^a-z0-9]','',value)

def public_url(url):
    parsed=urlparse(url)
    if parsed.scheme!='https' or not parsed.hostname or parsed.username or parsed.password:return False
    try:return all(ipaddress.ip_address(info[4][0]).is_global for info in socket.getaddrinfo(parsed.hostname,443,type=socket.SOCK_STREAM))
    except OSError:return False

def get(client,url,maximum):
    for _ in range(4):
        if not public_url(url):raise ValueError('Not a public HTTPS institution URL')
        with client.stream('GET',url) as response:
            if response.status_code in {301,302,303,307,308}:
                url=urljoin(url,response.headers.get('location',''));continue
            response.raise_for_status();chunks=[];size=0
            for chunk in response.iter_bytes():
                size+=len(chunk)
                if size>maximum:raise ValueError('Institution asset exceeds size limit')
                chunks.append(chunk)
            return b''.join(chunks),str(response.url)
    raise ValueError('Institution redirect limit exceeded')

def image_asset(body):
    if body.lstrip().startswith((b'<svg',b'<?xml')):
        body=body.replace(b'\r\n',b'\n').replace(b'\r',b'\n')
        body=re.sub(rb'[ \t]+(?=\n)',b'',body)
        if b'<!DOCTYPE' in body or b'<!ENTITY' in body:raise ValueError('Unsafe SVG declaration')
        tree=ET.fromstring(body)
        if not tree.tag.endswith('svg'):raise ValueError('Not an SVG')
        for node in tree.iter():
            tag=node.tag.split('}')[-1]
            if tag in {'script','foreignObject','iframe'}:raise ValueError('SVG contains active elements')
            if node.text and re.search(r'@import|url\(\s*["\x27]?(?:https?:|//|data:)',node.text,re.I):raise ValueError('SVG contains external styles')
            for key,value in node.attrib.items():
                embedded=tag=='image' and re.match(r'^data:image/(?:png|jpeg|webp|gif);base64,',value)
                if key.lower().startswith('on') or ('href' in key and not value.startswith('#') and not embedded) or re.search(r'url\(\s*["\x27]?(?:https?:|//|data:)',value,re.I):raise ValueError('SVG contains external content')
        return body,'svg'
    with Image.open(io.BytesIO(body)) as img:
        if img.width<16 or img.height<16 or img.width*img.height>16_000_000:raise ValueError('Image dimensions unsuitable for logo')
        img=img.convert('RGBA')
        if not img.getchannel('A').getbbox():raise ValueError('Institution image is fully transparent')
        img.thumbnail((320,160));out=io.BytesIO();img.save(out,format='PNG',optimize=True)
        return out.getvalue(),'png'

def candidates(body,base):
    soup=BeautifulSoup(body,'lxml');result=[]
    def logo_from_schema(obj):
        if isinstance(obj,list):
            for item in obj:logo_from_schema(item)
        elif isinstance(obj,dict):
            if isinstance(obj.get('@type'),str) and obj.get('@type') in {'Organization','NewsMediaOrganization','Corporation','BankOrCreditUnion'}:
                image=obj.get('logo')
                if isinstance(image,dict):image=image.get('url') or image.get('contentUrl')
                if isinstance(image,str):result.append((0,urljoin(base,image),'logo'))
            logo_from_schema(obj.get('@graph'))
    for script in soup.select('script[type="application/ld+json"]'):
        try:logo_from_schema(json.loads(script.get_text()))
        except (ValueError,TypeError):pass
    for node in soup.select('header img, .navbar img, .logo img, img'):
        description=' '.join([str(node.get('alt','')),str(node.get('class','')),str(node.get('id','')),str(node.get('src',''))]).lower()
        parent=node.find_parent('a');parent_url=urlparse(urljoin(base,parent['href'])) if parent and parent.get('href') else None
        home_link=parent_url and parent_url.hostname==urlparse(base).hostname and parent_url.path in {'/',''}
        identity_parent=node.find_parent(class_=re.compile(r'^(?:logo|brand|navbar-brand|site-branding)$',re.I)) or node.find_parent(id=re.compile(r'^(?:logo|brand)$',re.I))
        if not (home_link or identity_parent or (node.find_parent('header') and 'logo' in description)):continue
        if re.search(r'client|partner|fdic|bancnet|pesonet|facebook|instagram|twitter|pinterest|award|monsterinsights|analytics|ALCGC',description,re.I):continue
        src=node.get('data-src') or node.get('src')
        if not src or src.startswith('data:'):continue
        priority=1 if home_link or identity_parent else 3
        if re.search('white|reverse|footer|close|loading|partner',description):priority+=8
        result.append((priority,urljoin(base,src),'logo'))
    for node in soup.select('link[rel]'):
        rel=' '.join(node.get('rel',[]))
        if 'icon' in rel and node.get('href'):result.append((12 if 'apple' in rel else 15,urljoin(base,node['href']),'site icon'))
    return [(u,t) for _,u,t in sorted(set(result)) if u.startswith('https://')][:5]

def build_tasks(records_path=None):
    previous=json.loads(CATALOG.read_text(encoding='utf-8'))
    database=ROOT/'apps/laravel/database/database.sqlite'
    if records_path:
        records=json.loads(Path(records_path).read_text(encoding='utf-8'))
    elif database.exists():
        with sqlite3.connect(database.as_uri()+'?mode=ro',uri=True) as conn:
            records=[json.loads(r[0]) for r in conn.execute("select payload from money_records where kind in ('bank_fee','institution')")]
    else:records=json.loads(SNAPSHOT.read_text(encoding='utf-8'))['records']
    directory={normalize(r['title']):r for r in records if r['kind']=='institution' and r.get('website')}
    tasks={}
    def add(name,site,aliases,known=None,priority=2):
        identity=normalize(name)
        if not identity:return
        entry=tasks.setdefault(identity,{'name':name,'site':site,'aliases':set(),'known':known,'priority':priority})
        entry['aliases'].update([name,*aliases]);entry['priority']=min(entry['priority'],priority)
        if known:entry['known']=known
    for name,(site,aliases) in CURATED.items():add(name,site,aliases,priority=0)
    for row in previous:
        aliases=row.get('aliases',[row['name'],row['match']])
        mapped=next((name for name,(site,names) in CURATED.items() if normalize(row['name']) in {normalize(name),*[normalize(a) for a in names]}),row['name'])
        known=None if rejected(row) else row.get('remote_url') or (row['url'] if row['url'].startswith('https:') else None)
        add(mapped,row['source_url'],aliases,known,0)
    for source in json.loads(NEWS.read_text(encoding='utf-8')):add(source['name'],source['home'],[source['name']+' headlines',source['name']+' feed'],priority=1)
    for task in tasks.values():
        if task['name'] in REVIEWED_ASSETS:task['known']=REVIEWED_ASSETS[task['name']]
    # Only exact normalized identities are matched across BSP tables.
    for row in records:
        if row['kind'] not in {'bank_fee','institution'}:continue
        existing=next((t for t in tasks.values() if normalize(row['title']) in {normalize(a) for a in t['aliases']}),None)
        if existing:existing['aliases'].add(row['title']);continue
        site=row.get('website') or directory.get(normalize(row['title']),{}).get('website')
        if site:
            if site.startswith('http://'):site=site.replace('http://','https://',1)
            add(row['title'],site,[row['title']],priority=1 if row['kind']=='bank_fee' else 3)
    return sorted(tasks.values(),key=lambda t:(t['priority'],t['name'])),previous

def inspect(task):
    row={'name':task['name'],'source_url':task['site'],'checked_at':datetime.now(timezone.utc).isoformat(),'aliases':sorted(task['aliases'])}
    try:
        with httpx.Client(timeout=httpx.Timeout(20,connect=8),headers={'User-Agent':'Mozilla/5.0 (compatible; PesoLensBot/1.0; +public-civic-tracker; weekly identity cache)'}) as client:
            options=[]
            if task.get('known'):options.append((task['known'],'site icon' if re.search(r'favicon|apple-touch-icon|\.ico(?:[?#]|$)',task['known'],re.I) else 'logo'))
            # Known official assets are checked before a page request.
            for attempt in range(2):
                for candidate,kind in options[:3]:
                    try:
                        body,remote=get(client,candidate,2_000_000);asset,ext=image_asset(body)
                        if rejected({'name':task['name'],'remote_url':remote}):continue
                        filename=hashlib.sha256(normalize(task['name']).encode()).hexdigest()[:20]+'.'+ext
                        (ASSETS/filename).write_bytes(asset)
                        return {**row,'status':'ok','asset_type':kind,'url':'/assets/institutions/'+filename,'remote_url':remote,'sha256':hashlib.sha256(asset).hexdigest()}
                    except Exception:pass
                if attempt==0:
                    body,base=get(client,task['site'],5_000_000);options=candidates(body,base)
        raise ValueError('No validated logo or site icon in official page')
    except Exception as error:return {**row,'status':'unavailable','message':type(error).__name__+': '+str(error)[:150]}

def main(limit,names=None,records_path=None):
    ASSETS.mkdir(parents=True,exist_ok=True);tasks,previous=build_tasks(records_path)
    health=json.loads(REPORT.read_text(encoding='utf-8')) if REPORT.exists() else []
    health_by_name={normalize(r['name']):r for r in health};catalog={normalize(r['name']):r for r in previous if not rejected(r)}
    due=[t for t in tasks if (names and t['name'] in names) or (not names and (not (old:=health_by_name.get(normalize(t['name']))) or datetime.now(timezone.utc)-datetime.fromisoformat(old['checked_at'])>=timedelta(days=7)))]
    # Oldest checks first keep a bounded weekly batch from starving later banks.
    due.sort(key=lambda t:(health_by_name.get(normalize(t['name']),{}).get('checked_at',''),t['priority'],t['name']))
    updates=list(ThreadPoolExecutor(max_workers=3).map(inspect,due[:limit]))
    for row in updates:
        identity=normalize(row['name']);health_by_name[identity]=row
        if row['status']=='ok':catalog[identity]={**row,'match':row['name'],'checked_on':row['checked_at'][:10]}
    # Carry new exact aliases onto cached logos without another network request.
    for task in tasks:
        identity=normalize(task['name'])
        if identity in catalog:
            catalog[identity]['aliases']=sorted(task['aliases'])
            catalog[identity]['dark_background']=task['name'] in DARK_BACKGROUNDS
            for alias in task['aliases']:
                if normalize(alias)!=identity:catalog.pop(normalize(alias),None)
    # Git normalizes text assets to LF; keep recorded SVG hashes portable too.
    for identity,row in catalog.items():
        if not row['url'].startswith('/assets/institutions/') or not row['url'].endswith('.svg'):continue
        asset=ROOT/'apps/laravel/public'/row['url'].lstrip('/')
        if not asset.is_file() or asset.resolve().parent!=ASSETS.resolve():continue
        original=asset.read_bytes();normalized,_=image_asset(original)
        if original!=normalized:asset.write_bytes(normalized)
        row['sha256']=hashlib.sha256(normalized).hexdigest()
        if identity in health_by_name and health_by_name[identity].get('status')=='ok':health_by_name[identity]['sha256']=row['sha256']
    for path,rows in [(CATALOG,list(catalog.values())),(REPORT,list(health_by_name.values()))]:
        temporary=path.with_suffix('.tmp');temporary.write_text(json.dumps(rows,indent=2,ensure_ascii=False),encoding='utf-8');temporary.replace(path)
    print(json.dumps({'attempted':len(updates),'verified_local_assets':sum(str(r['url']).startswith('/assets/') for r in catalog.values()),'unavailable':sum(r['status']!='ok' for r in updates),'remaining_due':max(0,len(due)-limit)}))

if __name__=='__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--limit',type=int,default=40);parser.add_argument('--records',help='JSON records exported by Laravel from its configured database');parser.add_argument('--review-names',nargs='+',help='Explicit operator review of changed identity markup, bypassing TTL for named sites only');args=parser.parse_args();main(max(1,min(args.limit,600)),args.review_names,args.records)
