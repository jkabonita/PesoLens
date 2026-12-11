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
