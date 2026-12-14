import json
import threading

import httpx

from money import Fetcher


def test_parallel_feed_checks_reuse_bodies_and_isolate_failures(tmp_path):
    feeds = [('One','https://www.philstar.com/rss/business',{}),
             ('Two','https://www.abs-cbn.com/rss/business',{}),
             ('Other','https://www.bsp.gov.ph/',{})]
    calls = []
    together = threading.Barrier(2, timeout=5)

    def handler(request):
        calls.append(str(request.url))
        together.wait()
        return httpx.Response(503 if 'abs-cbn' in request.url.host else 200, content=b'feed')

    f = Fetcher(tmp_path)
    f.client = httpx.Client(transport=httpx.MockTransport(handler))
    f.prefetch_feeds(feeds)
    assert f.get('One headlines',feeds[0][1]) == b'feed'
    assert set(calls) == {feeds[0][1],feeds[1][1]}
    assert sorted(row['status'] for row in f.checks) == ['failed','ok']


def test_cache_recovery_and_identical_body_keeps_file(tmp_path):
    url = 'https://www.philstar.com/rss/business'
    calls = []

    def handler(request):
        calls.append(request.headers)
        return httpx.Response(200,content=b'body',headers={'ETag':'v1'} if len(calls)==1 else {})

    def check():
        f = Fetcher(tmp_path)
        f.client = httpx.Client(transport=httpx.MockTransport(handler))
        assert f.get('Example',url) == b'body'

    check()
    meta = next(tmp_path.glob('*.json'))
    body = meta.with_suffix('.bin')
    original = body.stat().st_mtime_ns
    data = json.loads(meta.read_text())
    data['checked_at'] = '2020-01-01T00:00:00+00:00'
    meta.write_text(json.dumps(data))
    check()
    assert original == body.stat().st_mtime_ns
    assert json.loads(meta.read_text())['etag'] is None
    meta.write_text('{')
    check()
    body.unlink()
    check()
    assert len(calls) == 4 and 'If-None-Match' not in calls[-1]
