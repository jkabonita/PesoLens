"""Rule-based URL parsing used only to recover attributed publisher links."""
import hashlib
import json
import os
import re
import time
from datetime import datetime, timezone, timedelta

import httpx
from crawl4ai_client import validate_source, html_source

ENDPOINT = 'https://api.cloud.llamaindex.ai/api/v2/parse'


class ParseError(ValueError):
    pass


class LlamaParser:
    def __init__(self, directory):
        self.directory = directory / 'llamaparse'
        self.directory.mkdir(parents=True, exist_ok=True)
        self.key = os.getenv('LLAMA_CLOUD_API_KEY', '')
        self.enabled = os.getenv('LLAMAPARSE_ENABLED', 'false').lower() in {'1', 'true'} and bool(self.key)
        self.limit = min(12, max(0, int(os.getenv('LLAMAPARSE_MAX_REQUESTS', '4'))))
        self.requests = 0
        self.stopped = False
        self.client = httpx.Client(timeout=25, follow_redirects=False)

    def close(self):
        self.client.close()

    def request(self, method, url, **kwargs):
        try:
            with self.client.stream(method, url, headers={'Authorization': 'Bearer ' + self.key}, **kwargs) as response:
                if response.status_code in {401, 402, 403, 429}:
                    self.stopped = True
                if response.status_code != 200:
                    raise ParseError(f'LlamaParse HTTP {response.status_code}; fallback unavailable')
                chunks = []; size = 0
                for chunk in response.iter_bytes():
                    size += len(chunk)
                    if size > 2_000_000:
                        raise ParseError('LlamaParse result exceeded size limit')
                    chunks.append(chunk)
                return json.loads(b''.join(chunks))
        except (httpx.HTTPError, ValueError, TypeError) as error:
            if isinstance(error, ParseError):
                raise
            raise ParseError('LlamaParse transport or response error') from None

    def get(self, url, hosts):
        validate_source(url, hosts)
        if not html_source(url):
            raise ParseError('LlamaParse fallback accepts publisher HTML only')
        path = self.directory / (hashlib.sha256(url.encode()).hexdigest() + '.json')
        old = json.loads(path.read_text()) if path.exists() else {}
        now = datetime.now(timezone.utc)
        recent = old.get('checked_at') and now < datetime.fromisoformat(old['checked_at']) + timedelta(days=1)
        pending = old.get('job_id') if old.get('pending_until', '') > now.isoformat() else None
        resume = pending and old.get('status') != 'ok' and old.get('next_poll_at', '') <= now.isoformat() and not old.get('terminal')
        if recent and not resume:
            if old.get('status') == 'ok':
                return old['markdown'], old['checked_at'], True
            raise ParseError('LlamaParse previous attempt cached until next daily check')
        if not self.enabled or self.stopped:
            raise ParseError('LlamaParse disabled or account request limit reached')
        state = {'checked_at': now.isoformat(), 'status': 'failed'}
        try:
            # Resume a pending job for up to one day; never resubmit a timed-out job in that interval.
            if not pending:
                if self.requests >= self.limit:
                    raise ParseError('LlamaParse daily run request budget reached')
                self.requests += 1
                job = self.request('POST', ENDPOINT, json={
                    'source_url': url, 'tier': 'fast', 'version': '2026-11-30',
                    'page_ranges': {'max_pages': 10},
                    'input_options': {'html': {'remove_navigation_elements': True, 'remove_fixed_elements': True}},
                    'output_options': {'markdown': {'annotate_links': True}, 'images_to_save': []},
                })
                pending = job.get('id', '')
                if not re.fullmatch(r'[A-Za-z0-9_-]{8,100}', pending):
                    raise ParseError('LlamaParse did not return a valid job identifier')
            state.update(job_id=pending, pending_until=old.get('pending_until') if pending == old.get('job_id') else (now + timedelta(days=1)).isoformat(), next_poll_at=(now + timedelta(hours=1)).isoformat())
            path.write_text(json.dumps(state), encoding='utf-8')
            deadline = time.monotonic() + 75
            for _ in range(30):
                if time.monotonic() >= deadline:
                    break
                result = self.request('GET', ENDPOINT + '/' + pending, params={'expand': 'markdown'})
                status = result.get('job', {}).get('status')
                if status == 'COMPLETED':
                    pages = result.get('markdown', {}).get('pages', [])
                    if not pages or any(p.get('success') is not True for p in pages):
                        raise ParseError('LlamaParse returned incomplete pages')
                    markdown = '\n\n'.join(p.get('markdown', '') for p in pages)
                    if not 20 < len(markdown) < 1_000_000:
                        raise ParseError('LlamaParse returned unusable content')
                    state.update(status='ok', markdown=markdown)
                    path.write_text(json.dumps(state), encoding='utf-8')
                    return markdown, state['checked_at'], False
                if status in {'FAILED', 'CANCELLED'}:
                    state['terminal'] = True
                    raise ParseError('LlamaParse URL job failed')
                time.sleep(2)
            raise ParseError('LlamaParse job pending; existing headlines retained')
        except ParseError:
            path.write_text(json.dumps(state), encoding='utf-8')
            raise
