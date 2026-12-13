"""Attributed official context for every section; never substitutes for numeric parsers."""
import hashlib
import json
import re
from datetime import datetime, timedelta
from pathlib import Path
from urllib.parse import quote, urljoin, urlparse, urldefrag

from bs4 import BeautifulSoup
from crawl4ai_client import validate_source

SOURCES = json.loads(Path(__file__).with_name('section_sources.json').read_text(encoding='utf-8'))
TTL = 79200


def parse_context(content, source, markdown=False):
    host = urlparse(source['url']).hostname
    hosts = {host, host.removeprefix('www.'), 'www.' + host.removeprefix('www.')}
    links = {}
    if markdown:
        pairs = []
        for match in re.finditer(r'\[([^\]\n]{8,250})\]\((https://[^\s)]+)\)', content):
            label, url = match.groups()
            if re.fullmatch(r'learn more|read more', label, re.I):
                headings = re.findall(r'^#{1,6}\s+(.+)$', content[:match.start()], re.M)
                if headings:
                    label = headings[-1].strip() + ': ' + label
            pairs.append((label, url))
        title = source['name']
        description = ''
    else:
        if isinstance(content, bytes):
            content = content.decode('utf-8', errors='replace')
        page = BeautifulSoup(content, 'lxml')
        title = source['name']
        desc = page.select_one('meta[name=description],meta[property="og:description"]')
        description = ' '.join(desc.get('content', '').split())[:360] if desc else ''
        scopes = page.select('#DeltaPlaceHolderMain, main, [role=main], article')
        scopes = [node for node in scopes if len(node.get_text(' ', strip=True)) > 100]
        primary = [a for node in scopes for a in node.select('a[href]')]
        anchors = primary + page.select('a[href]')
        pairs = []
        for anchor in anchors:
            label = anchor.get_text(' ', strip=True)
            if host == 'nwpc.dole.gov.ph' and label.lower() == 'download latest wage order':
                region = anchor.find_parent('div', class_='row')
                if region:
                    region_name = next(region.stripped_strings, '')
                    order = next((text for text in region.stripped_strings if text.startswith('WO No.')), '')
                    if region_name and order:
                        label = f'{region_name} wage order ({order})'
            if re.fullmatch(r'GAA 20[0-9]{2}', label):
                group = anchor.find_parent('details')
                heading = group.find('summary') if group else None
                if heading:
                    label = f"{label} {heading.get_text(' ', strip=True)}"
            if re.fullmatch(r'learn more|read more', label, re.I):
                container = anchor.find_parent('article')
                heading = container.select_one('h1,h2,h3,h4') if container else None
                if heading:
                    label = heading.get_text(' ', strip=True) + ': ' + label
            pairs.append((label, urljoin(source['url'], anchor['href'].strip())))
    for label, url in pairs:
        label = ' '.join(label.split())
        url = quote(urldefrag(url.strip())[0], safe=":/?[]@!$&'()*+,;=%")
        if not 8 <= len(label) <= 250 or label.lower().endswith(' logo') or not re.search(source['topics'], label, re.I):
            continue
        try:
            validate_source(url, hosts)
        except ValueError:
            continue
        if len(url) > 2048 or url.rstrip('/') == source['url'].rstrip('/') or urlparse(url).path.lower().endswith(('.exe', '.zip', '.apk')):
            continue
        if url not in links or len(label) > len(links[url]['title']):
            links[url] = {'title': label, 'url': url}
        if len(links) == 8:
            break
    if not links:
        raise ValueError('No relevant official links recovered; previous context retained')
    return {'kind': 'source_context', 'key': hashlib.sha256(source['url'].encode()).hexdigest(),
        'period': 'current', 'title': title, 'sections': source['sections'], 'description': description,
        'links': list(links.values()), 'published_at': None,
        'basis': 'Source-owned context links and available page description. Checked time is retrieval time; these links do not update calculator rules or verify publisher claims.'}


def collect_context(fetcher, records):
    for source in SOURCES:
        name = source['name'] + ' context'
        url = source['url']
        try:
            try:
                content = fetcher.get(name, url, True, ttl_seconds=TTL)
                try:
                    row = parse_context(content, source)
                except ValueError:
                    row = parse_context(fetcher.render(name, url, True, ttl_seconds=TTL), source)
            except Exception as direct_error:
                fetcher.invalid(name, direct_error)
                if not fetcher.fallback.enabled:
                    raise
                host = urlparse(url).hostname.removeprefix('www.')
                markdown, checked, cached = fetcher.fallback.get(url, {host, 'www.' + host})
                row = parse_context(markdown, source, markdown=True)
                fetcher.checks[:] = [c for c in fetcher.checks if c['url'] != url]
                fetcher.checks.append({'name': name, 'url': url, 'status': 'ok', 'cadence': 'daily',
                    'checked_at': checked, 'next_check_at': (datetime.fromisoformat(checked) + timedelta(days=1)).isoformat(),
                    'cached': cached, 'transport': 'llamaparse-fast', 'sha256': hashlib.sha256(markdown.encode()).hexdigest()})
            row['retrieval_method'] = next((c.get('transport', 'http') for c in reversed(fetcher.checks) if c['name'] == name), 'http')
            for check in fetcher.checks:
                if check['name'] == name and check['status'] == 'review':
                    check['status'] = 'ok'
                    check.pop('message', None)
            records.append({**row, 'source_name': name, 'source_url': url})
        except Exception as error:
            fetcher.invalid(name, error)
