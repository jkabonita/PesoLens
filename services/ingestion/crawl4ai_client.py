"""Bounded Crawl4AI Cloud HTML retrieval; source parsers remain authoritative."""
from __future__ import annotations

import json
import os
import re
import threading
import time
from dataclasses import dataclass
from urllib.parse import urlparse

import httpx
from bs4 import BeautifulSoup

ENDPOINT = 'https://api.crawl4ai.com/tools/scrape'
GOOGLE_NEWS_ENDPOINT = 'https://api.crawl4ai.com/tools/google-news'
MAX_BYTES = 12_000_000


class CrawlError(ValueError):
    """Safe to persist publicly: never includes provider bodies or credentials."""


def html_source(url):
    if (urlparse(url).hostname or '').startswith('api.'):
        return False
    path = urlparse(url).path.lower()
    return not (re.search(r'\.(?:pdf|xlsx?|csv|json|xml|zip|png|jpe?g|svg)$', path)
                or '/_api/' in path or '/api/' in path
                or re.search(r'(?:^|/)(?:feed|rss)(?:/|$)', path))


def validate_source(url, hosts):
    parsed = urlparse(url)
    if (parsed.scheme != 'https' or parsed.hostname not in hosts
            or parsed.username or parsed.password or parsed.port not in {None, 443}):
        raise CrawlError('Crawl4AI source is outside approved HTTPS sources')


def needs_rendering(content):
    if b'<' not in content:
        return False
    page = BeautifulSoup(content, 'lxml')
    title = page.title.get_text(' ', strip=True).lower() if page.title else ''
    if re.search(r'just a moment|access denied|attention required|verify.*human|captcha', title):
        return True
    for node in page(['script', 'style', 'nav', 'header', 'footer']):
        node.decompose()
    visible = page.get_text(' ', strip=True)
    return (len(visible) < 120 and bool(re.search(br'<script|id=["\'](?:app|root|__next)', content, re.I)))


@dataclass(frozen=True)
class CrawlPage:
    content: bytes
    final_url: str
    engine: str
    credits: float


class CloudCrawler:
    def __init__(self):
        self.enabled = os.getenv('CRAWL4AI_ENABLED', 'false').lower() in {'1', 'true'}
        self.key = os.getenv('CRAWL4AI_API_KEY', '')
        self.limit = min(50, max(0, int(os.getenv('CRAWL4AI_MAX_REQUESTS', '12'))))
        self.timeout = min(60, max(5, int(os.getenv('CRAWL4AI_TIMEOUT', '45'))))
        self.requests = 0
        self.credits = 0.0
        self.disabled_reason = None
        self.last_request = None
        self.lock = threading.Lock()
        self.client = httpx.Client(timeout=self.timeout + 10, follow_redirects=False)

    def close(self):
        self.client.close()

    def get(self, url, hosts):
        validate_source(url, hosts)
        if not html_source(url):
            raise CrawlError('Crawl4AI only retrieves HTML sources')
        if not self.enabled or not self.key:
            raise CrawlError('Crawl4AI is disabled or its API key is missing')
        payload = self.request(ENDPOINT, {'url': url, 'format': 'html', 'engine': 'auto',
            'proxy': 'standard', 'timeout': self.timeout, 'max_chars': MAX_BYTES})
        try:
            data = payload.get('data', {})
            credits = float(payload.get('usage', {}).get('credits', 0))
            if data.get('ok') is not True or data.get('truncated'):
                raise CrawlError('Crawl4AI returned an unsuccessful or truncated page')
            final_url = data.get('final_url')
            if not isinstance(final_url, str):
                raise CrawlError('Crawl4AI final source URL missing')
            validate_source(final_url, hosts)
            html = data.get('html')
            if not isinstance(html, str) or not html.strip():
                raise CrawlError('Crawl4AI returned no HTML')
            content = html.encode('utf-8')
            if len(content) > MAX_BYTES:
                raise CrawlError('Crawl4AI HTML size exceeded')
            if needs_rendering(content):
                raise CrawlError('Crawl4AI returned a challenge or empty JavaScript shell')
            engine = data.get('engine')
            if engine not in {'auto', 'http', 'fetch', 'archive', 'browser', 'browser-light', 'browser-heavy', 'playwright'}:
                engine = 'auto'
            return CrawlPage(content, final_url, engine, credits)
        except CrawlError:
            raise
        except Exception:
            raise CrawlError('Crawl4AI response failed validation') from None

    def google_news(self, query):
        payload = self.request(GOOGLE_NEWS_ENDPOINT, {'query': query, 'lang': 'en-PH', 'country': 'PH', 'limit': 12})
        rows = payload.get('rows')
        if not isinstance(rows, list) or len(rows) > 12:
            raise CrawlError('Crawl4AI Google News response has invalid rows')
        return rows

    def request(self, endpoint, body):
        if not self.enabled or not self.key:
            raise CrawlError('Crawl4AI is disabled or its API key is missing')
        # Serialize across wage-source threads and stay below the free 10 requests/minute.
        with self.lock:
            if self.disabled_reason:
                raise CrawlError(self.disabled_reason)
            if self.requests >= self.limit:
                raise CrawlError('Crawl4AI request limit reached; existing observations retained')
            if self.last_request is not None:
                time.sleep(max(0, 6.1 - (time.monotonic() - self.last_request)))
            self.requests += 1
            self.last_request = time.monotonic()
            try:
                with self.client.stream('POST', endpoint,
                        headers={'Authorization': 'Bearer ' + self.key, 'Crawl4AI-Fresh': 'true'},
                        json=body) as response:
                    if response.status_code in {401, 402, 403, 429}:
                        self.disabled_reason = f'Crawl4AI HTTP {response.status_code}; check credentials, credits or request limits'
                    if response.status_code != 200:
                        raise CrawlError(f'Crawl4AI HTTP {response.status_code}; source unavailable')
                    chunks = []; size = 0
                    for chunk in response.iter_bytes():
                        size += len(chunk)
                        if size > MAX_BYTES * 2:
                            raise CrawlError('Crawl4AI response size exceeded')
                        chunks.append(chunk)
                    payload = json.loads(b''.join(chunks))
                credits = float(payload.get('usage', {}).get('credits', 0))
                self.credits += credits
                return payload
            except CrawlError:
                raise
            except Exception:
                raise CrawlError('Crawl4AI request or response failed; existing observations retained') from None
