"""Bounded Google News discovery through Crawl4AI; only registered publishers."""
import hashlib
import json
from datetime import datetime, timedelta, timezone
from email.utils import parsedate_to_datetime
from urllib.parse import urlencode, urlparse

QUERIES = (
    'Philippines (economy OR inflation OR peso OR wages OR banking) when:3d',
    'Philippines (bitcoin OR cryptocurrency OR stablecoin OR "digital assets" OR "crypto trading") when:3d',
)
SECTION_QUERIES = (
    'Philippines minimum wage employment salary NWPC DOLE when:3d',
    'Philippines national budget DBM Senate appropriations when:3d',
    'Philippines BIR income tax SSS PhilHealth Pag-IBIG contributions when:3d',
    'Philippines DOE fuel oil diesel gasoline electricity prices when:3d',
    'Philippines peso exchange rate BSP banking savings transfer fees when:3d',
    'Philippines (PSEi OR "stock trading" OR investments OR bonds OR dividends) when:3d',
    'Philippines (loans OR lending OR mortgage OR "credit cards" OR pautang) when:3d',
)
TTL = 9000


def parse_discovery(items):
    from expansion import NEWS_SOURCES, headline
    rows = {}
    for item in items[:12]:
        if not isinstance(item, dict) or not isinstance(item.get('url'), str):
            continue
        host = urlparse(item['url']).hostname
        publisher = next((s for s in NEWS_SOURCES if host in s['hosts']), None)
        if not publisher:
            continue
        try:
            stamp = parsedate_to_datetime(item.get('published', ''))
            if not stamp.tzinfo or not datetime.now(timezone.utc) - timedelta(days=3) <= stamp <= datetime.now(timezone.utc):
                continue
            row = headline(item.get('title', ''), item['url'], set(publisher['hosts']), stamp.isoformat())
        except (ValueError, TypeError, OverflowError):
            continue
        if row:
            rows[row['key']] = {**row, 'publisher': publisher['name'], 'retrieval_method': 'crawl4ai-google-news',
                'publication_basis': 'Google News index; consult original publisher',
                'basis': 'Headline discovered through the Google News Philippine edition. Only registered publisher URLs are accepted. Index metadata is not independent verification of the reporting.'}
    return list(rows.values())


def collect_discovery(fetcher, records):
    crawler = getattr(fetcher, 'crawler', None)
    if not crawler or not crawler.enabled or not crawler.key:
        return
    directory = fetcher.directory / 'google-news'
    directory.mkdir(parents=True, exist_ok=True)
    section_index = int(datetime.now(timezone.utc).timestamp()) // 10800 % len(SECTION_QUERIES)
    queries = [('economy', QUERIES[0]), ('crypto', QUERIES[1]), ('section ' + str(section_index + 1), SECTION_QUERIES[section_index])]
    for label, query in queries:
        name = 'Google News PH ' + label
        url = 'https://news.google.com/search?' + urlencode({'q': query, 'hl': 'en-PH', 'gl': 'PH', 'ceid': 'PH:en'})
        path = directory / (hashlib.sha256(query.encode()).hexdigest() + '.json')
        old = json.loads(path.read_text(encoding='utf-8')) if path.exists() else {}
        now = datetime.now(timezone.utc)
        cached = bool(old and now < datetime.fromisoformat(old['checked_at']) + timedelta(seconds=TTL))
        check = {'name': name, 'url': url, 'cadence': 'hourly', 'cached': cached,
            'checked_at': old['checked_at'] if cached else now.isoformat(), 'transport': 'crawl4ai-google-news'}
        check['next_check_at'] = (datetime.fromisoformat(check['checked_at']) + timedelta(seconds=TTL)).isoformat()
        try:
            if cached:
                if old['status'] != 'ok':
                    raise ValueError('Previous discovery failure cached until next three-hour check')
                items = old['items']
            else:
                items = crawler.google_news(query)
            rows = parse_discovery(items)
            check.update(status='ok', sha256=hashlib.sha256(json.dumps(items, sort_keys=True).encode()).hexdigest(),
                message=f'{len(rows)} recent approved publisher links from {len(items)} discovery results')
            records.extend({**row, 'source_name': name} for row in rows)
            if not cached:
                path.write_text(json.dumps({**check, 'items': items}), encoding='utf-8')
        except Exception:
            check.update(status='failed', message='Google News discovery unavailable; publisher feeds and saved headlines remain available')
            if not cached:
                path.write_text(json.dumps(check), encoding='utf-8')
        fetcher.checks.append(check)
