import json
from datetime import datetime, timezone, timedelta
from email.utils import format_datetime
from types import SimpleNamespace

import httpx
import pytest

from crawl4ai_client import CloudCrawler, GOOGLE_NEWS_ENDPOINT
from news_discovery import parse_discovery, collect_discovery


def story(**changes):
    return {'title':'Philippine bitcoin market and bank rules','url':'https://bitpinas.com/news/bitcoin/?utm_source=google',
        'published':format_datetime(datetime.now(timezone.utc)-timedelta(hours=1)),**changes}


def test_discovery_requires_recent_registered_https_publisher_and_preserves_index_basis():
    rows=parse_discovery([story(),story(url='https://news.google.com/rss/articles/example'),
        story(url='https://evil.example/news'),story(url='https://bitpinas.com:8443/news'),
        story(published='missing'),story(published=format_datetime(datetime.now(timezone.utc)+timedelta(days=1))),
        story(published=format_datetime(datetime.now(timezone.utc)-timedelta(days=4)))])
    assert len(rows)==1 and rows[0]['publisher']=='BitPinas'
    assert rows[0]['source_url']=='https://bitpinas.com/news/bitcoin/'
    assert rows[0]['retrieval_method']=='crawl4ai-google-news' and 'index' in rows[0]['publication_basis']
    assert 'description' not in rows[0] # Search snippets are not publisher-provided descriptions.


def test_google_tool_contract_uses_shared_budget_and_safe_failure(monkeypatch):
    monkeypatch.setenv('CRAWL4AI_ENABLED','true');monkeypatch.setenv('CRAWL4AI_API_KEY','test-only-key')
    monkeypatch.setenv('CRAWL4AI_MAX_REQUESTS','1')
    c=CloudCrawler();c.client.close()
    def handler(request):
        assert str(request.url)==GOOGLE_NEWS_ENDPOINT and request.headers['Authorization']=='Bearer test-only-key'
        assert json.loads(request.content)=={'query':'test','lang':'en-PH','country':'PH','limit':12}
        return httpx.Response(200,json={'rows':[story()],'usage':{'credits':4}})
    c.client=httpx.Client(transport=httpx.MockTransport(handler))
    assert len(c.google_news('test'))==1 and c.requests==1 and c.credits==4
    with pytest.raises(ValueError,match='request limit'):c.google_news('test')
    c.close()


@pytest.mark.parametrize('failure',[False,True])
def test_discovery_cache_bounds_successes_and_failures(tmp_path,failure):
    calls=[]
    def google(query):
        calls.append(query)
        if failure:raise ValueError('private provider response')
        return [story()]
    crawler=SimpleNamespace(enabled=True,key='test-only-key',google_news=google)
    f=SimpleNamespace(crawler=crawler,directory=tmp_path,checks=[])
    records=[];collect_discovery(f,records);collect_discovery(f,records)
    assert len(calls)==3 and len(f.checks)==6 and all(c['cached'] for c in f.checks[3:])
    assert all('private' not in c.get('message','') for c in f.checks)
