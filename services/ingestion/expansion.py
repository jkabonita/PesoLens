"""Verified institution directory, disclosure matrix and headline-only news adapters."""
import hashlib
import io
import json
import re
from datetime import datetime, timezone, timedelta
from calendar import month_abbr
from urllib.parse import urlparse, urljoin, urlsplit, urlunsplit, parse_qsl, urlencode
from pathlib import Path

import feedparser
import pdfplumber
from bs4 import BeautifulSoup

FEES='https://www.bsp.gov.ph/PaymentAndSettlement/Fees.pdf'
DIRECTORY="https://www.bsp.gov.ph/_api/web/lists/getbytitle('Institutions')/items?$top=5000&$select=Title,Website,InstitutionTypeID3,Modified&$orderby=Title"
TYPES="https://www.bsp.gov.ph/_api/web/lists/getbytitle('Financial%20Institution')/items?$top=5000"
NEWS_SOURCES=json.loads(Path(__file__).with_name('news_sources.json').read_text(encoding='utf-8'))
def news_endpoints(sources):
    for publisher in sources:
        yield publisher['name'], publisher
        for section in publisher.get('sections', []):
            label = publisher['name'] + ' ' + section['name']
            yield label, {**section, 'hosts': publisher['hosts'], 'publisher': publisher['name']}

ENDPOINTS = dict(news_endpoints(NEWS_SOURCES))
FEEDS = [(name, config['url'], set(config['hosts'])) for name, config in ENDPOINTS.items()]
MONEY_TOPICS=re.compile(r'\b(?:econom(?:y|ic)|inflat\w*|bank\w*|budget\w*|appropriat\w*|bicam\w*|tax\w*|BIR|BSP|GDP|peso|dollar|currency|exchange rate|interest rate|wage\w*|salary|salaries|sahod|sweldo|employment|unemployment|job\w*|fuel|gasoline|diesel|kerosene|LPG|oil|energy|power|electric\w*|kuryente|presyo|langis|bilihin|pamasahe|transport fare|rice|food price|savings|deposit\w*|payment\w*|remittance\w*|InstaPay|PESONet|GCash|e-wallet|business\w*|trade|export\w*|import\w*|investment\w*|stock\w*|PSEi|treasury|debt|finance|financial|cost of living|poverty|SSS|PhilHealth|Pag-IBIG)\b',re.I)

def clean(value):return ' '.join(str(value or '').split())
def slug(value):return re.sub('[^a-z0-9]+','-',value.lower()).strip('-')

def parse_fees(content):
    records={};category='Rural bank';full=[]
    with pdfplumber.open(io.BytesIO(content)) as document:
        if len(document.pages)>12:raise ValueError('Fee disclosure exceeds expected page count')
        for page in document.pages:
            full.append(page.extract_text() or '')
            for table in page.extract_tables():
                if not table or not str(table[0][0]).startswith('Name of BSP'):continue
                for row in table[2:]:
                    if len(row)<6:continue
                    if not row[0]:
                        heading=clean(row[1]).upper()
                        if 'ELECTRONIC MONEY' in heading:category='E-wallet / EMI'
                        elif 'DIGITAL BANK' in heading:category='Digital bank'
                        elif 'RURAL BANK' in heading:category='Rural bank'
                        elif 'THRIFT' in heading:category='Thrift bank'
                        elif 'UNIVERSAL' in heading:category='Universal / commercial bank'
                        continue
                    name=clean(row[0]);note=re.search(r'(\d+)$',name)
                    name=re.sub(r'\d+$','',name).strip();key=slug(name)
                    fees=[clean(v) for v in row[2:6]]
                    if not all(re.fullmatch(r'(?:FREE|\*{1,2}|[₱$][\d,.]+(?:\s*[-–]\s*[\d,.]+)?)',v) for v in fees):
                        raise ValueError('Unrecognized fee cell for '+name)
                    notes=set(records.get(key,{}).get('note_ids',[]))
                    if note:notes.add(int(note[1]))
                    records[key]={'key':key,'title':name,'category':category,'pesonet_personal':fees[0],
                        'instapay_personal':fees[1],'pesonet_corporate':fees[2],'instapay_corporate':fees[3],
                        'note_ids':sorted(notes),'basis':'BSP digital-channel disclosure. FREE means a disclosed zero fee; conditions and footnotes still apply. ** = unavailable; * = receiver only. Currency symbols are preserved.'}
    txt='\n'.join(full);m=re.search(r'As of (\d{1,2} \w+ 20\d{2})',txt)
    if not m or len(records)<70:raise ValueError('Dated fee matrix coverage changed')
    day=datetime.strptime(m[1],'%d %B %Y').date().isoformat()
    if day>datetime.now(timezone(timedelta(hours=8))).date().isoformat():raise ValueError('Future fee source date')
    notes={}
    for match in re.finditer(r'(?:^|\n)(\d{1,2})\s+(\[[^\]]+\].*?)(?=\n\d{1,2}\s+\[|\nPage \d|\Z)',txt,re.S):
        notes[int(match[1])]=clean(match[2])
    for row in records.values():
        row.update(period=day,source_date=day,conditions=' '.join(notes.get(n,f'Footnote {n}: consult linked disclosure.') for n in row.pop('note_ids')) or 'No institution-specific footnote in this disclosure. Confirm account/channel eligibility with the institution.')
        if 'G-Xchange' in row['title']:row['display_name']='GCash · '+row['title']
        if 'DCPAY' in row['title']:row['display_name']='Coins.ph · '+row['title']
    return list(records.values())

def parse_directory(content,types):
    rows=json.loads(content)['value'];result=[]
    for row in rows:
        code=int(row['InstitutionTypeID3'])
        if code not in {3,4,5,7,8,9,10,12,13,14}:continue
        name=clean(row['Title']);website=clean(row.get('Website'))
        if website and not website.startswith(('https://','http://')):website='https://'+website
        if website and (urlparse(website).scheme not in {'https','http'} or not urlparse(website).hostname):website=None
        result.append({'key':slug(name),'title':name,'category':clean(types.get(code,'Bank')).lstrip('- '),
            'website':website,'period':row['Modified'][:10],'source_date':row['Modified'][:10],
            'basis':'BSP institution directory. Modification date is not a fee effective date. Missing product data remains unverified.'})
    if len(result)<200:raise ValueError('Bank directory coverage incomplete')
    return result

def canonical_link(link):
    p=urlsplit(link)
    query=urlencode([(k,v) for k,v in parse_qsl(p.query) if not k.lower().startswith('utm_') and k not in {'fbclid','gclid'}])
    return urlunsplit((p.scheme,p.netloc,p.path,query,''))

CRYPTO = re.compile(r'\b(?:crypto(?:currenc(?:y|ies)|assets?|s)?|bitcoin|ethereum|ether|solana|blockchain|stablecoins?|digital assets?|virtual assets?|web3|DeFi|BTC|ETH|USDT|USDC|PDAX|Binance|GCrypto)\b', re.I)
LOANS = re.compile(r'\b(?:loans?|LoanLite|microloans?|lenders?|lending|borrow(?:ing|ers?)?|mortgages?|credit cards?|credit scores?|microfinance|pautang|utang|pangungutang|pagpapautang|hulugan|BNPL|buy now pay later)\b', re.I)
INVESTMENTS = re.compile(r'\b(?:invest(?:s|ing|ments?|ors?)?|pamumuhunan|mamumuhunan|PSEi?|stocks?|share (?:prices?|sale|buyback)|shares (?:rise|fall|climb|drop|slide|end|close|gain|rally)|equities|securities|dividends?|IPOs?|REITs?|ETFs?|UITFs?|mutual funds?|MP2|bonds?|treasury (?:bills?|notes?)|T-bills?|forex|trading|traders?|capital markets?)\b', re.I)
PERSONAL_FINANCE = re.compile(r'\b(?:fintech|insurance|pensions?|savings|ipon|pag-iipon|e-wallets?|digital payments?|financial scams?|online scams?|wealth management)\b', re.I)

def news_topic(title):
    if CRYPTO.search(title):return 'crypto'
    if LOANS.search(title):return 'loans'
    if INVESTMENTS.search(title):return 'investments'
    if PERSONAL_FINANCE.search(title):return 'banking'
    if re.search(r'\b(?:fuels?|gasoline|diesel|kerosene|oil|LPG|energy|power|electric\w*|kuryente|langis)\b',title,re.I):return 'energy'
    if re.search(r'budget|appropriat|bicam|public spending',title,re.I):return 'budget'
    if re.search(r'\b(?:tax(?:es|ation|payer\w*|able)?|BIR)\b',title,re.I):return 'taxes'
    if re.search(r'\b(?:banks?|banking|deposits?|interest rates?|wallets?|InstaPay|PESONet|GCash|remittances?)\b',title,re.I):return 'banking'
    return 'economy'

def headline(title,link,hosts,published=None,business=False,topic_hint=None):
    title=clean(BeautifulSoup(title,'lxml').get_text(' ',strip=True))
    link=canonical_link(link)
    parsed=urlparse(link)
    if parsed.scheme!='https' or parsed.hostname not in hosts or parsed.username or parsed.password or parsed.port not in {None,443} or not 10<=len(title)<=400:return None
    category=news_topic(title)
    if topic_hint=='crypto' or (topic_hint and category=='economy'):category=topic_hint
    if not business and not MONEY_TOPICS.search(title) and category not in {'crypto','loans','investments','banking'}:return None
    if re.search(r'rice terraces.*cultural|cultural.*rice terraces',title,re.I):return None
    day=None
    if published:
        try:
            stamp=datetime.fromisoformat(str(published).replace('Z','+00:00'))
            if not stamp.tzinfo:stamp=stamp.replace(tzinfo=timezone(timedelta(hours=8)))
            stamp=stamp.astimezone(timezone.utc)
            if stamp>datetime.now(timezone.utc):return None
            day=stamp.isoformat()
        except (ValueError,TypeError):pass
    return {'kind':'news','key':hashlib.sha256(link.encode()).hexdigest(),'title':title,'source_url':link,
        'period':day,'published_at':day,'category':category,
        'basis':'Publisher headline only. Open the original article for reporting and context. An unavailable publication date is not replaced with the check date.'}

def parse_feed(content,hosts,business=True):
    feed=feedparser.parse(content)
    if not feed.entries:raise ValueError('No RSS/Atom headlines; possible access block')
    result=[]
    for item in feed.entries[:60]:
        link=item.get('link','');title=item.get('title','')
        stamp=item.get('published_parsed') or item.get('updated_parsed');day=None
        if stamp:day=datetime(*stamp[:6],tzinfo=timezone.utc).isoformat()
        tags={clean(tag.get('term')).casefold() for tag in item.get('tags',[])}
        hint='crypto' if tags & {'crypto','cryptocurrency','crypto news','global crypto news','blockchain'} else None
        row=headline(title,link,hosts,day,business,hint)
        if row and not any(r['key']==row['key'] for r in result):
            summary=clean(BeautifulSoup(item.get('summary',''),'lxml').get_text(' ',strip=True))
            if summary and summary!=title:row['description']=summary[:240]
            if item.get('author'):row['author']=clean(item['author'])[:100]
            result.append(row)
    return result

def parse_businessworld(content,url,hosts):
    # The section listings carry newer editions than the RSS feeds. Times are local to Manila.
    page = BeautifulSoup(content, 'lxml')
    section = urlparse(url).path
    rows = {}
    for card in page.select('.cs-entry__content')[:35]:
        anchor = card.select_one('.cs-entry__title a[href]')
        date = card.select_one('.cs-meta-date')
        if not anchor or not date:
            continue
        link = urljoin(url, anchor['href'])
        if not urlparse(link).path.startswith(section):
            continue
        try:
            stamp = datetime.strptime(clean(date.get_text()), '%B %d, %Y | %I:%M %p')
        except ValueError:
            continue
        hint = 'investments' if section == '/stock-market/' else None
        row = headline(anchor.get_text(' ', strip=True), link, hosts, stamp.isoformat(), True, hint)
        if row:
            rows[row['key']] = row
    if not rows:
        raise ValueError('No dated BusinessWorld section headlines')
    return list(rows.values())

def parse_listing(content,url,hosts):
    """Read public listing metadata, never infer a date from a page's check time."""
    soup=BeautifulSoup(content,'lxml');rows={};candidates=[]
    def walk(value):
        if isinstance(value,list):
            for item in value:walk(item)
        elif isinstance(value,dict):
            typ=value.get('@type',[]);typ=[typ] if isinstance(typ,str) else typ
            if any(t in {'NewsArticle','Article','ReportageNewsArticle','BlogPosting'} for t in typ):
                link=value.get('url') or value.get('mainEntityOfPage')
                if isinstance(link,dict):link=link.get('@id')
                if isinstance(link,str):candidates.append((value.get('headline',''),urljoin(url,link),value.get('datePublished')))
            for key in ['@graph','itemListElement','item','mainEntity']:walk(value.get(key))
    for script in soup.select('script[type="application/ld+json"]'):
        try:walk(json.loads(script.get_text()))
        except (ValueError,TypeError):pass
    for node in soup(['script','style','nav','footer','header','aside']):node.decompose()
    for a in soup.select('a[href]'):
        link=urljoin(url,a['href']);path=urlparse(link).path
        title_node=a.select_one('h1,h2,h3,h4,[class*="title"]')
        title=clean((title_node or a).get_text(' ',strip=True))
        if len(title)<18 or len(path.strip('/'))<12 or re.search(r'/(?:tag|category|author|page|search|topics?|section)/',path):continue
        if not (a.find(['h2','h3','h4']) or a.find_parent(['h2','h3','h4','article']) or re.search(r'title|headline',str(a.get('class',[])),re.I) or re.search(r'/articles?/|/posts?/|/20\d{2}/',path) or (len(path)>35 and path.count('-')>=3)):continue
        container=a.find_parent('article') or a.parent
        date=container.select_one('time[datetime]')
        stamp=date.get('datetime') if date else None
        if not stamp:
            printed=re.search(r'\b(\d{1,2} (?:January|February|March|April|May|June|July|August|September|October|November|December) 20\d{2}|(?:January|February|March|April|May|June|July|August|September|October|November|December) \d{1,2},? 20\d{2})\b',a.get_text(' ',strip=True))
            if printed:
                for fmt in ['%d %B %Y','%B %d, %Y','%B %d %Y']:
                    try:stamp=datetime.strptime(printed[1],fmt).date().isoformat();break
                    except ValueError:pass
                if printed[1] in title:title=title.split(printed[1])[0].strip()
        if urlparse(url).hostname in {'dzrh.com.ph','www.dzrh.com.ph'}:title=re.sub(r'^(?:Nation|Business|World|Economy|News|\d+)\s+','',title)
        candidates.append((title,link,stamp))
    for title,link,day in candidates[:150]:
        row=headline(title,link,hosts,day)
        if row:
            if day and re.fullmatch(r'20\d{2}-\d{2}-\d{2}',day):row['publication_precision']='day'
            if row['key'] not in rows or row['published_at']:rows[row['key']]=row
    # A changed layout or JavaScript shell is a parser failure, not an empty successful feed.
    if not candidates:raise ValueError('No server-rendered headlines; publisher may require JavaScript')
    return list(rows.values())[:35]

def parse_fuel_news(content,published):
    s=BeautifulSoup(content,'lxml');heading=s.find('h1')
    title=clean(heading.get_text()) if heading else ''
    if not title or re.search(r'\b(?:seen|may|might|expected|forecast|possible|likely|could)\b',title,re.I):raise ValueError('Fuel forecast or uncertain headline')
    body=s.select_one('article,.article-body,.article__content,#article_content') or s
    for n in body(['script','style','nav','footer','header']):n.decompose()
    txt=clean(body.get_text(' ',strip=True))
    # Explicit date required; no inferred Tuesday or product grade.
    d=re.search(r'(?:effective|starting|on Tuesday|on Monday|on Wednesday|on Thursday|on Friday|on Saturday|on Sunday)\s*(?:at \d[^,]{0,20},?\s*)?(?:Tuesday,?\s*)?(January|February|March|April|May|June|July|August|September|October|November|December|Jan\.?|Feb\.?|Mar\.?|Apr\.?|Jun\.?|Jul\.?|Aug\.?|Sep\.?|Sept\.?|Oct\.?|Nov\.?|Dec\.?)\s+(\d{1,2})(?:,?\s+(20\d{2}))?',txt,re.I)
    if not d:raise ValueError('No explicit fuel effective date')
    month=d[1].replace('.','')[:3].title();year=int(d[3] or published[:4])
    day=datetime.strptime(f'{year} {month} {d[2]}','%Y %b %d').date().isoformat()
    result=[]
    for product in ['gasoline','diesel','kerosene']:
        patterns=[product+r'.{0,45}?(?:by|of)\s*(?:P|PHP|₱)\s*(\d+(?:\.\d+)?)',r'(?:P|PHP|₱)\s*(\d+(?:\.\d+)?).{0,30}?(?:for|on|in)\s+(?:the price of\s+)?'+product]
        matches=[m for p in patterns for m in re.finditer(p,txt,re.I)]
        if not matches:raise ValueError('Three explicit fuel amounts required')
        m=matches[0];context=txt[max(0,m.start()-90):min(len(txt),m.end()+65)]
        down=bool(re.search(r'rollback|cut|decreas|reduc|lower',context,re.I));up=bool(re.search(r'hike|increas|raise',context,re.I))
        if down==up:raise ValueError('Ambiguous direction')
        value=float(m[1])*(-1 if down else 1)
        if abs(value)>30:raise ValueError('Implausible adjustment')
        result.append({'kind':'fuel_news','key':product,'title':product.capitalize(),'period':day,'effective_date':day,
            'value':value,'unit':'PHP per liter change','conditions':'Announced adjustment reported by publisher; stations and product grades can differ.',
            'evidence':context,'published_at':published,'reporting':'News report; not a DOE bulletin'})
    return result

def parse_markdown_links(markdown,hosts):
    """Read only explicit links; OCR dates and body text never become financial values."""
    rows={}
    for title,link in re.findall(r'(?<!!)\[([^\]\n]{10,400})\]\((https://[^\s)]+)\)',markdown):
        if re.search(r'/(?:tag|category|author|page|search|news/(?:business|national))/?$',urlparse(link).path):continue
        row=headline(title,link,hosts)
        if row:rows[row['key']]={**row,'retrieval_method':'llamaparse-fast','basis':'Publisher link recovered by rule-based LlamaParse. Publication time unavailable; read the original reporting.'}
    if not rows:raise ValueError('No relevant source-linked headlines in fallback output')
    return list(rows.values())[:35]


def retrieve_news(fetcher,name,url,hosts,config):
    endpoints=[{'url':url,'mode':config.get('mode','feed'),'business':config.get('business',True)},*config.get('alternates',[])]
    errors=[]
    for index,endpoint in enumerate(endpoints[:3]):
        source=name+' headlines' if index==0 else name+' alternate '+str(index)
        target=endpoint['url'];mode=endpoint['mode']
        try:
            content=fetcher.get(source,target,True,ttl_seconds=9000)
            if mode=='discovery':
                links=[]
                for node in BeautifulSoup(content,'lxml').select('a[href],link[href]'):
                    candidate=urljoin(target,node['href'])
                    if urlparse(candidate).hostname in hosts and candidate!=target and re.search(r'feed|rss|\.xml',candidate,re.I):links.append(candidate)
                links=sorted(set(links),key=lambda v:('business' not in v.lower(),len(v)))
                if not links:raise ValueError('Publisher RSS directory exposes no retrievable feed')
                target=links[0];source=name+' feed';content=fetcher.get(source,target,True,ttl_seconds=9000);mode='feed'
            if mode=='businessworld':
                rows=parse_businessworld(content,target,hosts)
            elif mode=='html':
                try:rows=parse_listing(content,target,hosts)
                except ValueError:
                    if not hasattr(fetcher,'render'):raise
                    rows=parse_listing(fetcher.render(source,target,True,ttl_seconds=9000),target,hosts)
            else:rows=parse_feed(content,hosts,endpoint.get('business',config.get('business',False)))
            # Successful alternate gets the stable publisher health name. Failed endpoints remain visible.
            if hasattr(fetcher,'checks'):
                for check in fetcher.checks:
                    if check['name']==name+' headlines' and check['name']!=source:check['name']=name+' primary endpoint'
                for check in fetcher.checks:
                    if check['name']==source:check['name']=name+' headlines'
                source=name+' headlines'
            return rows,source
        except Exception as error:
            fetcher.invalid(source,error);errors.append(error)
    parser=getattr(fetcher,'fallback',None)
    if parser and parser.enabled:
        target=config.get('home',url)
        try:
            markdown,checked,cached=parser.get(target,hosts)
            rows=parse_markdown_links(markdown,hosts)
            check={'name':name+' headlines','url':target,'status':'ok','cadence':'daily','checked_at':checked,
                'next_check_at':(datetime.fromisoformat(checked)+timedelta(days=1)).isoformat(),'cached':cached,
                'transport':'llamaparse-fast','sha256':hashlib.sha256(markdown.encode()).hexdigest()}
            for old in fetcher.checks:
                if old['name']==name+' headlines':old['name']=name+' primary endpoint'
            fetcher.checks[:]=[c for c in fetcher.checks if c['url']!=target]
            fetcher.checks.append(check)
            return rows,check['name']
        except Exception as error:
            errors.append(error)
            for check in reversed(fetcher.checks):
                if check['name'].startswith(name+' '):
                    check['message']=(check.get('message','Publisher endpoint unavailable')+'; '+str(error))[:300]
                    break
    raise ValueError('Publisher endpoints unavailable or parser needs review') from errors[-1]


def collect_news(fetcher,records):
    from news_discovery import collect_discovery
    collect_discovery(fetcher,records)
    fuel_count=0
    # Rotate the first source so restricted publishers share the finite paid fallback budget.
    offset=(int(datetime.now(timezone.utc).timestamp())//10800)%len(FEEDS) if FEEDS else 0
    feeds=FEEDS[offset:]+FEEDS[:offset]
    if hasattr(fetcher,'prefetch_feeds'):fetcher.prefetch_feeds(feeds)
    for name,url,hosts in feeds:
        try:
            config=ENDPOINTS.get(name,{'mode':'feed','business':True})
            rows,record_source=retrieve_news(fetcher,name,url,hosts,config)
            for row in rows:
                records.append({**row,'source_name':record_source,'publisher':config.get('publisher',name)})
                if row['category']!='energy' or fuel_count>=4 or not row['published_at']:continue
                if not re.search(r'gasoline|diesel|kerosene|fuel price|oil price|pump price',row['title'],re.I):continue
                if re.search(r'\b(?:seen|may|might|expected|forecast|possible|likely|could)\b|next week',row['title'],re.I):continue
                fuel_count+=1;article_name=name+' fuel report '+str(fuel_count)
                try:
                    body=fetcher.get(article_name,row['source_url'],True)
                    for fuel in parse_fuel_news(body,row['published_at']):records.append({**fuel,'source_name':article_name,'source_url':row['source_url']})
                except Exception as error:fetcher.invalid(article_name,error)
        except Exception as error:fetcher.invalid(name+' headlines',error)

def collect_weekly(fetcher,records):
    try:
        for row in parse_fees(fetcher.get('BSP transfer fee disclosure',FEES)):records.append({'kind':'bank_fee','source_name':'BSP transfer fee disclosure','source_url':FEES,**row})
    except Exception as error:fetcher.invalid('BSP transfer fee disclosure',error)
    try:
        types={int(r['Code']):r['Title'] for r in json.loads(fetcher.get('BSP institution types',TYPES))['value']}
        for row in parse_directory(fetcher.get('BSP bank directory',DIRECTORY),types):records.append({'kind':'institution','source_name':'BSP bank directory','source_url':DIRECTORY,**row})
    except Exception as error:fetcher.invalid('BSP bank directory',error)
    try:fetcher.get('Senate budget transparency portal','https://budget-transparency-portal.senate.gov.ph/')
    except Exception:pass
    for name,url,parser in [
        ('BSP policy rate','https://www.bsp.gov.ph/statistics/Financial%20System%20Accounts/BSPrates_rrp_data.aspx',parse_rrp),
        ('BSP international reserves','https://www.bsp.gov.ph/Statistics/External/tab4_gir.aspx',parse_gir),
    ]:
        try:
            for row in parser(fetcher.get(name,url)):
                records.append({'kind':'economy','source_name':name,'source_url':url,**row})
        except Exception as error:fetcher.invalid(name,error)
    collect_tax_sources(fetcher)


def parse_rrp(content):
    soup=BeautifulSoup(content,'lxml')
    if 'Target Reverse Repurchase' not in soup.get_text():raise ValueError('RRP table title changed')
    rows=[[clean(c.get_text(' ',strip=True)) for c in tr.find_all(['td','th'],recursive=False)] for tr in soup.select('tr')]
    header=next((row for row in rows if len(row)==13 and re.fullmatch(r'20\d{2}',row[0]) and row[1]=='January' and row[-1]=='December'),None)
    if not header:raise ValueError('RRP year/month headers changed')
    year=int(header[0]);result=[];today=datetime.now(timezone(timedelta(hours=8))).date()
    for row in rows:
        if len(row)!=13 or not row[0].isdigit() or not 1<=int(row[0])<=31:continue
        for month,value in enumerate(row[1:],1):
            if not re.fullmatch(r'\d+(?:\.\d+)?',value):continue
            try:day=datetime(year,month,int(row[0])).date()
            except ValueError:continue
            if day>today:continue
            rate=float(value)
            if not 0<=rate<=50:raise ValueError('Policy rate outside range')
            result.append({'key':'policy-rate','title':'BSP target RRP rate','period':day.isoformat(),'value':rate,'unit':'% per annum','basis':'BSP daily target reverse repurchase rate. A policy rate, not a retail deposit or loan offer.'})
    if not result:raise ValueError('No dated policy observations')
    return result


def expanded_cells(tr):
    result=[]
    for cell in tr.find_all(['td','th'],recursive=False):
        span=int(cell.get('colspan',1))
        if not 1<=span<=100:raise ValueError('Unexpected table width')
        result.extend([clean(cell.get_text(' ',strip=True))]*span)
    return result


def parse_gir(content):
    soup=BeautifulSoup(content,'lxml');rows=[expanded_cells(tr) for tr in soup.select('tr')]
    if 'in million US' not in clean(soup.get_text()):raise ValueError('Reserve unit changed')
    years=next((r for r in rows if sum(bool(re.fullmatch(r'20\d{2}',v)) for v in r)>12),None)
    months=next((r for r in rows if sum(v[:3] in month_abbr[1:] for v in r)>12),None)
    amounts=next((r for r in rows if any(v=='Gross International Reserves' for v in r)),None)
    if not years or not months or not amounts or not len(years)==len(months)==len(amounts):raise ValueError('Reserve columns changed')
    result=[];today=datetime.now(timezone(timedelta(hours=8))).date().isoformat()
    for year,month,value in zip(years,months,amounts):
        if not re.fullmatch(r'20\d{2}',year) or month[:3] not in month_abbr[1:]:continue
        if not re.fullmatch(r'\d[\d,]*(?:\.\d+)?',value):continue
        period=f'{year}-{list(month_abbr).index(month[:3]):02d}-01'
        amount=float(value.replace(',',''))
        if period>today:continue
        if not 0<amount<1_000_000:raise ValueError('Reserve amount outside expected million USD range')
        result.append({'key':'international-reserves','title':'Gross international reserves','period':period,'value':amount,'unit':'USD million','basis':'BSP international reserves, in million US dollars. Latest source month may be preliminary; revisions are retained by period.'})
    if not result:raise ValueError('No dated reserve observations')
    return result


def collect_tax_sources(fetcher):
    # Source monitoring never rewrites legal calculator rules without review.
    rules=[
        ('BIR withholding tables','https://bir-cms-ws.bir.gov.ph/api/pub/templates/192/datasets?per_page=3000','d37e6b0aed61f4e862b12e318e3c89341bbbabc409243296c500c8b959b76ee4'),
        ('SSS contribution schedule','https://www.sss.gov.ph/wp-content/uploads/2024/12/Cir-2024-006-Employers-scaled.jpg','40d94c495166faea45196c151c838ec4f6263d32d77128421edab95e611014b0'),
        ('PhilHealth premium advisory','https://www.philhealth.gov.ph/advisories/2025/PA2025-0002.pdf','f760befe41609171d5bf58a2e053f9db8915d5ab5c79badb3c9ebb2888027328'),
    ]
    for name,url,approved_hash in rules:
        try:
            body=fetcher.get(name,url)
            if hashlib.sha256(body).hexdigest()!=approved_hash:
                raise ValueError('Tax source changed since reviewed calculator version; legal review required')
        except Exception as error:fetcher.invalid(name,error)
    name='Pag-IBIG contribution circular'
    try:
        url='https://www.pagibigfund.gov.ph/document/pdf/circulars/provident/HDMF%20Circular%20No.%20460%20-%20Increase%20in%20the%20Maximum%20Fund%20Salary.pdf'
        body=fetcher.get(name,url)
        if not body.startswith(b'%PDF'):raise ValueError('Source returned a browser challenge instead of the circular')
        raise ValueError('Circular retrieved; contribution interpretation requires review before clearing the calculator warning')
    except Exception as error:fetcher.invalid(name,error)
