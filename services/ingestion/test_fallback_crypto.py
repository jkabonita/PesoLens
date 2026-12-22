import json
from datetime import datetime, timezone, timedelta

import httpx
import pytest

from crypto import COINS, PAPRIKA_IDS, parse_market, parse_coinpaprika, parse_history, collect_crypto
from llamaparse_client import LlamaParser, ParseError, ENDPOINT
from expansion import parse_markdown_links, parse_feed


def markets():
    return [{'id':key,'name':key.title(),'symbol':'BTC','last_updated':datetime.now(timezone.utc).isoformat(),
             'current_price':10,'market_cap':1000,'total_volume':100,'market_cap_rank':1,
             'price_change_percentage_24h':-1,'price_change_percentage_7d_in_currency':2} for key in COINS]


def paprika_markets():
    return [{'id':key,'name':value.title(),'symbol':'BTC','rank':1,
             'last_updated':datetime.now(timezone.utc).isoformat(),
             'quotes':{'USD':{'price':10,'market_cap':1000,'volume_24h':100,
                              'percent_change_24h':-1,'percent_change_7d':2}}} for key,value in PAPRIKA_IDS.items()]


def test_independent_quotes_preserve_timestamps_and_unavailable_fields():
    data=paprika_markets();rows=parse_coinpaprika(json.dumps(data),'CoinPaprika')
    assert {row['key'] for row in rows}==COINS
    assert rows[0]['provider_updated_at']==data[0]['last_updated']
    assert rows[0]['value']==10 and rows[0]['change_24h_percent']==-1
    assert rows[0]['asset_url']=='https://coinpaprika.com/coin/btc-bitcoin/'
    assert all(row['high_24h'] is None and row['low_24h'] is None for row in rows)
    for bad in [data[:-1],data+[data[0]],{'error':'unavailable'}]:
        with pytest.raises(ValueError):parse_coinpaprika(json.dumps(bad),'CoinPaprika')


@pytest.mark.parametrize('field,value',[('price',False),('price',0),('market_cap',float('nan')),('volume_24h',-1)])
def test_independent_provider_cannot_bypass_numeric_validation(field,value):
    data=paprika_markets();data[0]['quotes']['USD'][field]=value
    with pytest.raises(ValueError):parse_coinpaprika(json.dumps(data),'CoinPaprika')


def test_independent_provider_rejects_stale_or_missing_usd_quotes():
    data=paprika_markets();data[0]['last_updated']=(datetime.now(timezone.utc)-timedelta(days=1)).isoformat()
    with pytest.raises(ValueError):parse_coinpaprika(json.dumps(data),'CoinPaprika')
    data=paprika_markets();data[0]['quotes']={}
    with pytest.raises(ValueError):parse_coinpaprika(json.dumps(data),'CoinPaprika')


def test_two_provider_outages_recover_quotes_without_fabricating_history():
    class Fetcher:
        def __init__(self):self.calls=[];self.errors=[]
        def get(self,name,url,daily,ttl_seconds):
            self.calls.append(name)
            assert ttl_seconds==3000
            if name=='CoinPaprika public fallback':return json.dumps(paprika_markets())
            raise ValueError('Upstream unavailable or rate limited')
        def invalid(self,name,error):self.errors.append(name)
    f=Fetcher();records=[];collect_crypto(f,records)
    assert len(records)==5 and all(row['kind']=='crypto' for row in records)
    assert all(row['provider']=='CoinPaprika public fallback' for row in records)
    assert f.calls.count('CoinPaprika public fallback')==1 and len(f.calls)==13


def test_market_requires_all_core_coins_and_preserves_provider_timestamp():
    data=markets();rows=parse_market(json.dumps({'coins':data}),'Aggregator')
    assert len(rows)==5 and rows[0]['period']==data[0]['last_updated']
    assert all(r['unit']=='USD per coin' for r in rows)
    with pytest.raises(ValueError):parse_market(json.dumps(data[:-1]),'Aggregator')


@pytest.mark.parametrize('field,value',[('current_price',0),('current_price',True),('market_cap',float('nan')),
    ('total_volume',-1),('last_updated',''),('last_updated','2099-01-01T00:00:00Z'),
    ('last_updated',(datetime.now(timezone.utc)-timedelta(days=1)).isoformat())])
def test_market_rejects_unusable_values(field,value):
    data=markets();data[0][field]=value
    with pytest.raises(ValueError):parse_market(json.dumps(data),'Provider')


def test_crypto_provider_failure_uses_validated_fallback():
    class Fetcher:
        def __init__(self):self.errors=[]
        def get(self,name,url,daily,ttl_seconds):
            assert ttl_seconds==3000
            if name.startswith('Crypto Data Aggregator'):return b'{"error":"unavailable"}'
            if 'history' in name:return json.dumps({'prices':history_prices()})
            return json.dumps(markets())
        def invalid(self,name,error):self.errors.append(name)
    f=Fetcher();records=[];collect_crypto(f,records)
    assert len(records)==10 and len(f.errors)==6
    assert all(r['provider']=='CoinGecko direct fallback' for r in records)
    assert len([r for r in records if r['kind']=='crypto_history'])==5


def history_prices():
    end=datetime.now(timezone.utc)
    return [[(end-timedelta(hours=168-i)).timestamp()*1000,100+i/10] for i in range(169)]


def test_history_preserves_provider_points_and_rejects_bad_series():
    prices=history_prices()
    row=parse_history(json.dumps({'prices':prices}),'bitcoin','Provider')
    assert row['prices']==prices and row['currency']=='USD' and row['period']=='rolling-7d'
    for bad in [prices[:30],list(reversed(prices)),prices[:-10],prices[:60]+prices[70:],prices+[prices[-1]],
            [[p[0],False] for p in prices],[[p[0],float('nan')] for p in prices]]:
        with pytest.raises(ValueError):parse_history(json.dumps({'prices':bad}),'bitcoin','Provider')


def parser(monkeypatch,tmp_path,handler):
    monkeypatch.setenv('LLAMAPARSE_ENABLED','true');monkeypatch.setenv('LLAMA_CLOUD_API_KEY','test-only-key')
    p=LlamaParser(tmp_path);p.client.close();p.client=httpx.Client(transport=httpx.MockTransport(handler));return p


def test_llamaparse_contract_and_cache(monkeypatch,tmp_path):
    calls=[]
    def handler(request):
        calls.append(request)
        assert request.headers['Authorization']=='Bearer test-only-key'
        assert request.url.host=='api.cloud.llamaindex.ai'
        if request.method=='POST':
            body=json.loads(request.content);assert body['tier']=='fast' and body['page_ranges']['max_pages']==10
            return httpx.Response(200,json={'id':'pjb-test123'})
        assert request.url.params['expand']=='markdown'
        return httpx.Response(200,json={'job':{'status':'COMPLETED'},'markdown':{'pages':[{'success':True,'markdown':'[Philippine economy update](https://www.pna.gov.ph/article/economy-update)'}]}})
    p=parser(monkeypatch,tmp_path,handler)
    markdown,checked,cached=p.get('https://www.pna.gov.ph/news/business',{'www.pna.gov.ph'})
    assert not cached and p.requests==1 and len(calls)==2
    assert p.get('https://www.pna.gov.ph/news/business',{'www.pna.gov.ph'})==(markdown,checked,True)
    assert len(calls)==2
    rows=parse_markdown_links(markdown,{'www.pna.gov.ph'})
    assert rows[0]['published_at'] is None and rows[0]['retrieval_method']=='llamaparse-fast'


@pytest.mark.parametrize('status',[401,402,403,429])
def test_fallback_stops_on_account_errors_and_sanitizes(monkeypatch,tmp_path,status):
    calls=[]
    def handler(request):calls.append(request);return httpx.Response(status,text='test-only-key private account')
    p=parser(monkeypatch,tmp_path,handler)
    for url in ['https://www.pna.gov.ph/news/business','https://www.pna.gov.ph/']:
        with pytest.raises(ParseError) as error:p.get(url,{'www.pna.gov.ph'})
        assert 'test-only-key' not in str(error.value)
    assert len(calls)==1


def test_unapproved_url_never_submits_a_parse_job(monkeypatch,tmp_path):
    p=parser(monkeypatch,tmp_path,lambda _:pytest.fail('No request permitted'))
    for url in ['https://evil.example/','http://www.pna.gov.ph/','https://www.pna.gov.ph/file.pdf']:
        with pytest.raises(ValueError):p.get(url,{'www.pna.gov.ph'})
    assert p.requests==0


def test_pending_job_resumes_without_another_submission(monkeypatch,tmp_path):
    import hashlib
    url='https://www.pna.gov.ph/news/business'
    def handler(request):
        assert request.method=='GET'
        return httpx.Response(200,json={'job':{'status':'COMPLETED'},'markdown':{'pages':[{'success':True,'markdown':'[Philippine economy update](https://www.pna.gov.ph/article/economy-update)'}]}})
    p=parser(monkeypatch,tmp_path,handler);now=datetime.now(timezone.utc)
    path=p.directory/(hashlib.sha256(url.encode()).hexdigest()+'.json')
    path.write_text(json.dumps({'status':'failed','checked_at':(now-timedelta(hours=2)).isoformat(),
        'job_id':'pjb-test123','pending_until':(now+timedelta(hours=22)).isoformat(),'next_poll_at':(now-timedelta(hours=1)).isoformat()}))
    assert p.get(url,{'www.pna.gov.ph'})[2] is False
    assert p.requests==0


def test_fallback_filters_links_and_feed_descriptions_are_plain_text():
    markdown='[Philippine inflation update](https://evil.example/story) [Bitcoin market price rises](https://www.pna.gov.ph/article/bitcoin-price)'
    rows=parse_markdown_links(markdown,{'www.pna.gov.ph'})
    assert len(rows)==1 and rows[0]['category']=='crypto'
    rss='<rss><channel><item><title>Bank savings rate</title><link>https://www.pna.gov.ph/article/bank-rate</link><description>&lt;script&gt;bad()&lt;/script&gt;&lt;p&gt;A short publisher summary&lt;/p&gt;</description></item></channel></rss>'
    row=parse_feed(rss,{'www.pna.gov.ph'})[0]
    assert row['description']=='A short publisher summary'
