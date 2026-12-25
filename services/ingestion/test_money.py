import io,json
from datetime import timedelta
from pathlib import Path
from types import SimpleNamespace
from zipfile import ZipFile
import httpx
import pytest
import money

def pdf_text(monkeypatch,value):
    monkeypatch.setattr(money,'PdfReader',lambda _:SimpleNamespace(pages=[SimpleNamespace(extract_text=lambda:value)]))

def test_budget_total_requires_fiscal_context_not_agency_requests(monkeypatch):
    pdf_text(monkeypatch,'From Php 11.690 trillion in agency funding proposals. The proposed Php 7.200 trillion FY 2027 National Budget represents a prudent investment.')
    result=money.parse_budget(b'',2027,'proposal')
    assert result[0]['value']==7_200_000_000_000
    with pytest.raises(ValueError):money.parse_budget(b'',2026,'enacted')

def test_budget_stage_not_inferred_from_senate_word(monkeypatch):
    pdf_text(monkeypatch,'The Php 7.200 trillion FY 2027 National Budget was presented to the Senate.')
    assert money.parse_budget(b'',2027,'proposal')[0]['stage']=='proposal'

def test_transfer_allowance_and_paid_fee_are_kept_together():
    row=money.parse_gotyme_transfer('<p>Get 20 FREE InstaPay transfers to any bank monthly. After that, pay only ₱9 per transfer.</p>'.encode())[0]
    assert (row['free_transfers'],row['fee_php'],row['unlimited_free'])==(20,9,False)
    with pytest.raises(ValueError):money.parse_gotyme_transfer(b'Free transfers available. Fees may apply.')

def test_savings_tiers_are_not_reported_as_unconditional_maximum():
    row=money.parse_mari_savings(b'3.25% interest p.a. applies to users with account balances up to PHP1,000,000. For account balances in excess of PHP1,000,000, 3.75% interest p.a. shall apply.')[0]
    assert row['rate_percent']==3.25 and row['upper_rate_percent']==3.75
    assert row['rate_type']=='tiered'

def test_weekly_cache_and_failure_cache_prevent_repeated_requests(tmp_path):
    calls=[]
    def handler(request):
        calls.append(request.url)
        return httpx.Response(200,content=b'verified content',headers={'ETag':'"v1"'})
    f=money.Fetcher(tmp_path);f.client=httpx.Client(transport=httpx.MockTransport(handler))
    url='https://www.gotyme.com.ph/move-money'
    assert f.get('bank',url)==f.get('bank',url)==b'verified content'
    assert len(calls)==1
    later=money.Fetcher(tmp_path);later.client=httpx.Client(transport=httpx.MockTransport(handler))
    assert later.get('bank',url)==b'verified content'
    assert len(calls)==1 and later.checks[-1]['cached'] is True
    bad='https://www.mayabank.ph/savings/'
    f.client=httpx.Client(transport=httpx.MockTransport(lambda r:httpx.Response(403)))
    with pytest.raises(httpx.HTTPStatusError):f.get('blocked',bad)
    f.client=httpx.Client(transport=httpx.MockTransport(lambda r:pytest.fail('Cached failure must not contact source')))
    with pytest.raises(ValueError):f.get('blocked',bad)

def test_direct_news_retry_uses_fresh_publishers_without_spending_or_erasing_cache(monkeypatch,tmp_path):
    import expansion
    url='https://www.philstar.com/rss/business'
    monkeypatch.setattr(expansion,'FEEDS',[('Philstar',url,{'www.philstar.com'})])
    calls=[]
    def send(client,request,**kwargs):
        calls.append(str(request.url))
        assert str(request.url)==url
        return httpx.Response(503 if len(calls)==1 else 200,request=request,content=b'''
            <rss><channel><item><title>Philippine inflation report</title>
            <link>https://www.philstar.com/business/report</link></item></channel></rss>''')
    monkeypatch.setattr(httpx.Client,'send',send)
    cache=tmp_path/'cache'
    first=money.Fetcher(cache)
    with pytest.raises(httpx.HTTPStatusError):first.get('Philstar headlines',url,True,ttl_seconds=9000)
    meta=next(cache.glob('*.json'));before=meta.read_bytes()
    monkeypatch.setenv('CRAWL4AI_ENABLED','true');monkeypatch.setenv('CRAWL4AI_API_KEY','test-only')
    monkeypatch.setenv('LLAMAPARSE_ENABLED','true');monkeypatch.setenv('LLAMA_CLOUD_API_KEY','test-only')
    report=money.run(tmp_path/'report.json',cache,'news',direct_news=True)
    assert calls==[url,url] and meta.read_bytes()==before
    assert report['checks'][0]['cached'] is False and report['records'][0]['kind']=='news'
    assert report['crawl4ai']['requests']==report['llamaparse']['requests']==0


def test_http_validators_and_daily_interval(tmp_path):
    f=money.Fetcher(tmp_path);url=money.FX
    f.client=httpx.Client(transport=httpx.MockTransport(lambda r:httpx.Response(200,content=b'old',headers={'ETag':'"v1"'})))
    f.get('fx',url,True)
    meta=next(tmp_path.glob('*.json'));d=json.loads(meta.read_text());d['checked_at']=(money.NOW()-timedelta(days=2)).isoformat();meta.write_text(json.dumps(d))
    def not_modified(request):
        assert request.headers['If-None-Match']=='"v1"'
        return httpx.Response(304)
    f=money.Fetcher(tmp_path)
    f.client=httpx.Client(transport=httpx.MockTransport(not_modified))
    assert f.get('fx',url,True)==b'old'
    assert f.checks[-1]['changed'] is False
    assert (money.datetime.fromisoformat(f.checks[-1]['next_check_at'])-money.datetime.fromisoformat(f.checks[-1]['checked_at'])).total_seconds()==86400

def test_unapproved_sources_and_redirects_are_rejected(tmp_path):
    f=money.Fetcher(tmp_path)
    with pytest.raises(ValueError):f.get('bad','http://127.0.0.1/secrets')
    with pytest.raises(ValueError):f.get('bad','https://example.com/')
    f.client=httpx.Client(transport=httpx.MockTransport(lambda r:httpx.Response(302,headers={'Location':'http://127.0.0.1/private'})))
    with pytest.raises(ValueError,match='redirect outside'):f.get('redirect',money.FX)


def test_approved_https_redirect_is_followed_and_cached(tmp_path):
    requested=[]
    def handler(request):
        requested.append(str(request.url))
        return httpx.Response(302,headers={'Location':'https://www.bsp.gov.ph/official-feed'}) if len(requested)==1 else httpx.Response(200,content=b'verified body')
    f=money.Fetcher(tmp_path);f.client=httpx.Client(transport=httpx.MockTransport(handler))
    assert f.get('BSP redirected',money.FX,True)==b'verified body'
    assert f.checks[0]['final_url']=='https://www.bsp.gov.ph/official-feed'
    assert f.get('BSP redirected',money.FX,True)==b'verified body'
    assert len(requested)==2

def test_fuel_forecasts_are_not_published_as_price_changes(monkeypatch):
    pdf_text(monkeypatch,'As of 24 November 2026. Gasoline may decrease by Php 3.00/L next week.')
    with pytest.raises(ValueError):money.parse_fuel(b'')
    pdf_text(monkeypatch,'As of 24 November 2026. Domestic pump prices decreased by: Php 3.00L for gasoline, Php 2.60/L for diesel, Php 1.60/L for kerosene. The 47th price movement')
    assert [r['value'] for r in money.parse_fuel(b'')]==[-3,-2.6,-1.6]

def test_gdp_distinguishes_annual_and_cumulative_periods():
    html='<p>Constant 2018 prices; Q1-Q3</p><table><tr><td>Item</td><td></td><td></td><td>2023</td><td>2024</td><td>2025</td><td>2025</td><td>2026</td></tr><tr><td>Growth Rate (in percent)</td></tr><tr><td></td><td>Gross Domestic Product</td><td></td><td>5.5</td><td>5.7</td><td>4.4</td><td>4.9</td><td>2.5</td></tr></table>'
    rows=money.parse_gdp(html)
    assert rows[-1]['period']=='2026-Q1-Q3' and rows[2]['period']=='2025'


def test_market_api_spaces_live_requests_without_delaying_cache_hits(monkeypatch,tmp_path):
    clock=[0.0];sleeps=[];calls=[]
    monkeypatch.setattr(money.time,'monotonic',lambda:clock[0])
    def sleep(seconds):sleeps.append(seconds);clock[0]+=seconds
    monkeypatch.setattr(money.time,'sleep',sleep)
    def handler(request):calls.append(clock[0]);return httpx.Response(200,content=b'{}')
    f=money.Fetcher(tmp_path);f.client=httpx.Client(transport=httpx.MockTransport(handler))
    url='https://api.coingecko.com/api/v3/coins/bitcoin/market_chart?vs_currency=usd&days=7'
    f.get('bitcoin',url,True,ttl_seconds=3000)
    f.get('bitcoin',url,True,ttl_seconds=3000)
    f.get('ethereum',url.replace('bitcoin','ethereum'),True,ttl_seconds=3000)
    assert calls==[0,15] and sleeps==[15]


def test_market_rate_limit_defers_remaining_calls_and_recovers_next_run(monkeypatch,tmp_path):
    monkeypatch.setattr(money.time,'sleep',lambda _:pytest.fail('A rate limit must not retry in this run'))
    calls=[];url='https://api.coingecko.com/api/v3/coins/usd-coin/market_chart?vs_currency=usd&days=7'
    def limited(request):calls.append(request);return httpx.Response(429)
    f=money.Fetcher(tmp_path);f.client=httpx.Client(transport=httpx.MockTransport(limited))
    with pytest.raises(httpx.HTTPStatusError):f.get('usdc',url,True,ttl_seconds=3000)
    with pytest.raises(ValueError,match='remaining live requests deferred'):
        f.get('tether',url.replace('usd-coin','tether'),True,ttl_seconds=3000)
    assert len(calls)==1
    import hashlib
    meta=tmp_path/(hashlib.sha256(url.encode()).hexdigest()+'.json')
    old=json.loads(meta.read_text())
    assert (money.datetime.fromisoformat(old['next_check_at'])-money.datetime.fromisoformat(old['checked_at'])).total_seconds()==120
    later=money.Fetcher(tmp_path);later.client=httpx.Client(transport=httpx.MockTransport(lambda _:pytest.fail('Cooldown remains active')))
    with pytest.raises(ValueError,match='Previous check failed'):later.get('usdc',url,True,ttl_seconds=3000)
    old['checked_at']=(money.NOW()-timedelta(minutes=3)).isoformat();meta.write_text(json.dumps(old))
    recovered=money.Fetcher(tmp_path);recovered.client=httpx.Client(transport=httpx.MockTransport(lambda _:httpx.Response(200,content=b'fresh series')))
    assert recovered.get('usdc',url,True,ttl_seconds=3000)==b'fresh series'
    recovered_check=recovered.checks[-1]
    assert (money.datetime.fromisoformat(recovered_check['next_check_at'])-money.datetime.fromisoformat(recovered_check['checked_at'])).total_seconds()==3000


@pytest.mark.parametrize('direction,bounds', [('increased', (0.6,0.65)), ('decreased', (-0.65,-0.6))])
def test_fuel_range_preserves_both_endpoints_and_effective_window(monkeypatch,direction,bounds):
    pdf_text(monkeypatch,f'As of 07 December 2026. Oil companies implemented price adjustments effective 08 through 14 December 2026. Domestic pump prices {direction} by: Php 2.90/L for gasoline, Php 1.30/L for diesel, Php 0.60/L to 0.65/L for kerosene The 49th price movement')
    row=money.parse_fuel(b'')[-1]
    assert row['value'] is None and (row['value_min'],row['value_max'])==bounds
    assert row['period']=='2026-12-07' and row['effective_period']=='08 through 14 December 2026'


@pytest.mark.parametrize('adjustment',['Php 1/L for diesel','Php 2/L to 1/L for kerosene','Php 0.6/L or Php 0.7/L for kerosene'])
def test_fuel_rejects_duplicate_product_or_ambiguous_amount(monkeypatch,adjustment):
    pdf_text(monkeypatch,'As of 07 December 2026 Domestic pump prices increased by: P2/L for gasoline, P1/L for diesel, '+adjustment+' The 49th price movement')
    with pytest.raises(ValueError):money.parse_fuel(b'')
