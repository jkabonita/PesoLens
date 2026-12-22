"""Retrieval boundaries, source-cache upgrades and provider failure behavior."""
import hashlib
import json
from datetime import timedelta

import httpx
import pytest

import crawl4ai_client as cloud
import money
from refresh import fetch

URL = 'https://www.dzrh.com.ph/'


@pytest.mark.parametrize('url',['https://api.coinpaprika.com/v1/tickers?quotes=USD',
                                'https://api.coingecko.com/api/v3/coins/markets'])
def test_market_api_failures_never_use_metered_html_fallback(monkeypatch,tmp_path,url):
    monkeypatch.setenv('CRAWL4AI_ENABLED','true')
    f=money.Fetcher(tmp_path)
    f.client.close()
    f.client=httpx.Client(transport=httpx.MockTransport(lambda _:httpx.Response(403)))
    monkeypatch.setattr(f.crawler,'get',lambda *args:pytest.fail('JSON API sent to HTML crawler'))
    with pytest.raises(httpx.HTTPStatusError):f.get('Market API',url,True,ttl_seconds=3000)
    assert f.checks[-1]['status']=='failed'

HTML = '<html><title>News</title><article><h2>Philippine inflation and bank rates</h2><p>' + 'Verified reporting. ' * 15 + '</p></article></html>'


@pytest.fixture(autouse=True)
def offline_environment(monkeypatch):
    monkeypatch.setenv('CRAWL4AI_ENABLED', 'false')
    monkeypatch.delenv('CRAWL4AI_API_KEY', raising=False)
    monkeypatch.setattr(cloud.time, 'sleep', lambda _: None)


def crawler(monkeypatch, handler=None):
    monkeypatch.setenv('CRAWL4AI_ENABLED', 'true')
    monkeypatch.setenv('CRAWL4AI_API_KEY', 'test-only-key')
    c = cloud.CloudCrawler()
    c.client.close()
    c.client = httpx.Client(transport=httpx.MockTransport(handler or (lambda _: response())))
    return c


def response(**updates):
    return httpx.Response(200, json={'data': {'ok': True, 'html': HTML, 'final_url': URL, 'engine': 'browser', **updates}, 'usage': {'credits': 0.8}})


def test_cloud_contract_and_credentials_only_go_to_provider(monkeypatch):
    def handler(request):
        assert str(request.url) == cloud.ENDPOINT
        assert request.headers['Authorization'] == 'Bearer test-only-key'
        assert request.headers['Crawl4AI-Fresh'] == 'true'
        assert json.loads(request.content) == {'url': URL, 'format': 'html', 'engine': 'auto', 'proxy': 'standard', 'timeout': 45, 'max_chars': cloud.MAX_BYTES}
        return response()
    c = crawler(monkeypatch, handler)
    page = c.get(URL, {'www.dzrh.com.ph'})
    assert page.content == HTML.encode() and page.final_url == URL
    assert c.requests == 1 and c.credits == 0.8


@pytest.mark.parametrize('url', ['http://www.dzrh.com.ph/', 'https://evil.example/', 'https://www.dzrh.com.ph:8443/', 'https://user:password@www.dzrh.com.ph/', money.FX])
def test_unapproved_sources_and_binary_files_never_spend_credits(monkeypatch, url):
    c = crawler(monkeypatch, lambda _: pytest.fail('No network request permitted'))
    with pytest.raises(cloud.CrawlError):
        c.get(url, money.HOSTS)
    assert c.requests == 0


@pytest.mark.parametrize('updates', [{'final_url': 'https://evil.example/'}, {'final_url': 'http://127.0.0.1/'}, {'ok': False}, {'truncated': True}, {'html': ''}, {'html': '<title>Just a moment...</title><script>challenge()</script>'}])
def test_unusable_html_and_unapproved_final_urls_are_rejected(monkeypatch, updates):
    c = crawler(monkeypatch, lambda _: response(**updates))
    with pytest.raises(cloud.CrawlError):
        c.get(URL, money.HOSTS)


@pytest.mark.parametrize('status', [401, 402, 403, 429])
def test_account_failures_stop_more_cloud_calls_and_do_not_echo_response(monkeypatch, status):
    calls = []
    def handler(request):
        calls.append(request)
        return httpx.Response(status, text='private test-only-key account details')
    c = crawler(monkeypatch, handler)
    for _ in range(2):
        with pytest.raises(cloud.CrawlError) as error:
            c.get(URL, money.HOSTS)
        assert 'test-only-key' not in str(error.value) and 'account details' not in str(error.value)
    assert len(calls) == 1


def test_budget_stops_requests_without_retrying_billable_scrapes(monkeypatch):
    monkeypatch.setenv('CRAWL4AI_MAX_REQUESTS', '1')
    c = crawler(monkeypatch)
    c.get(URL, money.HOSTS)
    with pytest.raises(cloud.CrawlError, match='request limit'):
        c.get(URL, money.HOSTS)
    assert c.requests == 1


def test_blocked_html_falls_back_once_and_persists_cache(monkeypatch, tmp_path):
    f = money.Fetcher(tmp_path)
    f.crawler = crawler(monkeypatch)
    def direct(request):
        assert 'Authorization' not in request.headers
        return httpx.Response(403)
    f.client = httpx.Client(transport=httpx.MockTransport(direct))
    assert f.get('DZRH', URL, True) == HTML.encode()
    assert f.get('DZRH', URL, True) == HTML.encode()
    assert f.crawler.requests == 1 and f.checks[0]['transport'] == 'crawl4ai'
    later = money.Fetcher(tmp_path)
    later.crawler.client = httpx.Client(transport=httpx.MockTransport(lambda _: pytest.fail('Cached cloud result')))
    assert later.render('DZRH', URL, True) == HTML.encode()
    assert later.checks[0]['cached'] is True


def test_first_cloud_run_upgrades_cached_http_failure(monkeypatch, tmp_path):
    f = money.Fetcher(tmp_path)
    f.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(403)))
    with pytest.raises(httpx.HTTPStatusError):
        f.get('DZRH', URL, True)
    later = money.Fetcher(tmp_path); later.crawler = crawler(monkeypatch)
    later.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(403)))
    assert later.render('DZRH', URL, True) == HTML.encode()
    assert later.crawler.requests == 1


def test_failed_cloud_attempt_is_cached_and_retains_old_body(monkeypatch, tmp_path):
    f = money.Fetcher(tmp_path)
    f.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(200, content=b'previous verified body')))
    f.get('DZRH', URL, True)
    meta = tmp_path / (hashlib.sha256(URL.encode()).hexdigest() + '.json')
    old = json.loads(meta.read_text()); old['checked_at'] = (money.NOW() - timedelta(days=2)).isoformat(); meta.write_text(json.dumps(old))
    later = money.Fetcher(tmp_path); later.crawler = crawler(monkeypatch, lambda _: httpx.Response(402))
    with pytest.raises(cloud.CrawlError):
        later.render('DZRH', URL, True)
    assert meta.with_suffix('.bin').read_bytes() == b'previous verified body'
    again = money.Fetcher(tmp_path)
    again.client = httpx.Client(transport=httpx.MockTransport(lambda _: pytest.fail('Failed source must stay cached')))
    with pytest.raises(ValueError, match='Previous check failed'):
        again.render('DZRH', URL, True)


def test_javascript_shell_uses_cloud_but_binary_and_redirect_errors_do_not(monkeypatch, tmp_path):
    f = money.Fetcher(tmp_path); f.crawler = crawler(monkeypatch)
    f.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(200, content=b'<div id="app"></div><script src="app.js"></script>')))
    assert f.get('DZRH', URL, True) == HTML.encode()
    f.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(403)))
    with pytest.raises(httpx.HTTPStatusError):
        f.get('FX', money.FX, True)
    f.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(302, headers={'Location': 'https://evil.example/'})))
    with pytest.raises(ValueError, match='redirect outside'):
        f.get('GoTyme', 'https://www.gotyme.com.ph/')
    assert f.crawler.requests == 1


def test_parser_retry_is_bounded_and_parser_review_is_persistent(monkeypatch, tmp_path):
    f = money.Fetcher(tmp_path); f.crawler = crawler(monkeypatch)
    f.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(200, content=b'<html>outdated layout</html>')))
    f.get('DZRH', URL, True)
    assert f.render('DZRH', URL, True) == HTML.encode()
    f.invalid('DZRH', ValueError('headline layout changed'))
    f.render('DZRH', URL, True)
    assert f.crawler.requests == 1
    meta = json.loads(next(tmp_path.glob('*.json')).read_text())
    assert meta['status'] == 'review' and meta['crawl4ai_attempted'] is True


def test_wage_pages_fall_back_but_psa_api_keeps_original_payload(monkeypatch, tmp_path):
    c = crawler(monkeypatch, lambda _: response(final_url='https://nwpc.dole.gov.ph/ncr/'))
    client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(403)))
    assert fetch(client, 'https://nwpc.dole.gov.ph/ncr/', tmp_path, 'ncr.html', crawler=c) == HTML.encode()
    def api(request):
        assert json.loads(request.content) == {'query': []}
        return httpx.Response(200, json={'data': []})
    client = httpx.Client(transport=httpx.MockTransport(api))
    assert json.loads(fetch(client, 'https://openstat.psa.gov.ph/PXWeb/api/v1/en/DB/table', tmp_path, 'api.json', {'query': []}, c)) == {'data': []}
    assert c.requests == 1


def test_wage_transport_errors_use_cloud_once(monkeypatch, tmp_path):
    c = crawler(monkeypatch, lambda _: response(final_url='https://nwpc.dole.gov.ph/ncr/'))
    def timeout(request):
        raise httpx.ReadTimeout('Source timeout', request=request)
    client = httpx.Client(transport=httpx.MockTransport(timeout))
    assert fetch(client, 'https://nwpc.dole.gov.ph/ncr/', tmp_path, 'ncr.html', crawler=c) == HTML.encode()
    assert c.requests == 1


def test_failed_paid_source_waits_twelve_hours_while_direct_checks_resume(monkeypatch, tmp_path):
    f = money.Fetcher(tmp_path); f.crawler = crawler(monkeypatch, lambda _: httpx.Response(503))
    f.client = httpx.Client(transport=httpx.MockTransport(lambda _: httpx.Response(403)))
    with pytest.raises(cloud.CrawlError):f.get('DZRH', URL, True, ttl_seconds=9000)
    meta = tmp_path / (hashlib.sha256(URL.encode()).hexdigest() + '.json')
    old = json.loads(meta.read_text()); old['checked_at'] = (money.NOW() - timedelta(hours=3)).isoformat(); meta.write_text(json.dumps(old))
    later = money.Fetcher(tmp_path); later.crawler = crawler(monkeypatch, lambda _: pytest.fail('Paid source cooldown must hold'))
    direct = []
    def handler(request):
        direct.append(request); return httpx.Response(403)
    later.client = httpx.Client(transport=httpx.MockTransport(handler))
    with pytest.raises(ValueError, match='cooldown'):later.get('DZRH', URL, True, ttl_seconds=9000)
    assert len(direct) == 1 and later.crawler.requests == 0
