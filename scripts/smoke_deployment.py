"""Exercise public pages, API access controls, CSRF-protected tools, CSVs and images."""
import argparse
import hashlib
import json
import time
from pathlib import Path
from urllib.parse import urljoin, urlparse

import httpx
from bs4 import BeautifulSoup

ROOT = Path(__file__).resolve().parents[1]
PAGES = ['/', '/wages', '/economy', '/exchange', '/global', '/budgets', '/banks', '/fuel', '/news', '/crypto', '/taxes', '/location', '/sources', '/about']


def smoke(url, wait, revision=None):
    with httpx.Client(base_url=url.rstrip('/'), timeout=90, follow_redirects=True) as client:
        deadline = time.monotonic() + wait
        while True:
            try:
                response = client.get('/healthz')
                assert response.status_code == 200 and response.json()['status'] == 'ok'
                assert urlparse(url).hostname in ('localhost', '127.0.0.1') or response.json()['database'] == 'pgsql'
                assert not revision or response.json().get('revision') == revision
                break
            except (httpx.HTTPError, AssertionError, ValueError):
                if time.monotonic() >= deadline:
                    raise RuntimeError('Deployment did not become healthy within the requested wait') from None
                time.sleep(10)
        assets = set(); crypto_page = None; csrf_token = None
        for path in PAGES:
            response = client.get(path)
            assert response.status_code == 200, (path, response.status_code)
            page = BeautifulSoup(response.content, 'lxml')
            if path == '/crypto':crypto_page = page
            csrf_token = page.select_one('meta[name=csrf-token]')['content']
            assert not page.select('a[href^="/api/"]'), path
            if path == '/about':
                assert page.select_one('main img[src$="/assets/developer.webp"]')
                assert 'Jancee Kenn Abonita' in page.select_one('main figcaption').get_text()
            assert page.find('h1') and len(page.select('main')) == 1, path
            assert len(page.select('nav[aria-label="Main navigation"] a')) >= 9, path
            for node in page.select('img[src], link[rel="stylesheet"][href], script[src]'):
                asset = urljoin(url, node.get('src') or node['href'])
                if urlparse(asset).netloc == urlparse(url).netloc:
                    assets.add(asset)
        for path in ['/api/v1/money', '/api/v1/dashboard', '/api/v1/refresh-status']:
            assert client.get(path).status_code == 404, path
        for path in ['ask', 'taxes/calculate', 'location/map', 'location/device']:
            assert client.post('/api/v1/' + path, json={}).status_code == 404, path
        assert client.post('/tools/taxes/calculate', json={'gross': 30000, 'basic': 30000}).status_code == 419
        client.headers.update({'Accept': 'application/json', 'X-CSRF-TOKEN': csrf_token})
        ask = client.post('/tools/ask', json={'question': 'What is the current peso rate to dollar?'})
        assert ask.status_code == 200
        answer = ask.json()
        assert answer.get('answered_at') and answer.get('answers')
        assert answer['answers'][0]['title'].startswith('1 USD = ₱')
        assert 'BSP reference bulletin' in answer['answers'][0]['text']
        assert answer['answers'][0].get('url', '').startswith('https://')
        assert crypto_page is not None
        assert crypto_page.select('[data-crypto-asset]')
        assert crypto_page.select('[data-chart-range]')
        tax = client.post('/tools/taxes/calculate', json={'gross': 30000, 'basic': 30000})
        assert tax.status_code == 200 and tax.json()['amounts']['take_home'] == 26542.45
        mapped = client.post('/tools/location/map', json={'country_code': 'PH', 'province': 'Cebu'})
        assert mapped.status_code == 200 and mapped.json()['region'] == 'VII'
        device = client.post('/tools/location/device', json={'latitude': 1.35, 'longitude': 103.82})
        assert device.status_code == 200 and device.json()['region'] is None
        assert client.post('/tools/taxes/calculate', json={'gross': -1}, headers={'Accept': 'application/json'}).status_code == 422
        for path in ['/exports/money.csv', '/exports/regional-data.csv']:
            response = client.get(path)
            assert response.status_code == 200 and 'text/csv' in response.headers.get('content-type', '')
            assert len(response.content.splitlines()) > 10
        for path in sorted(assets):
            response = client.get(path)
            assert response.status_code == 200 and response.content, path
            assert not response.headers.get('content-type', '').startswith('text/html'), path
        assert client.get('/.env').status_code in [403, 404]
        assert client.get('/up').status_code == 200
        result = {'host': urlparse(url).netloc, 'pages': len(PAGES), 'api_access_controls_and_public_tools': 'passed', 'assets': len(assets)}
        print(json.dumps(result, ensure_ascii=False))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('url')
    parser.add_argument('--wait', type=int, default=120)
    parser.add_argument('--revision', help='Wait for this exact deployed Git commit before exercising the app')
    args = parser.parse_args()
    smoke(args.url, args.wait, args.revision)
