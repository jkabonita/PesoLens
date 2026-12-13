"""Discover feeds and branding from publisher-owned pages, without directories."""
import json
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import urljoin

import httpx
from bs4 import BeautifulSoup

SITES = [
    ('Rappler', 'https://www.rappler.com/'),
    ('VERA Files', 'https://verafiles.org/'),
    ('INQUIRER.net', 'https://business.inquirer.net/'),
    ('Philstar', 'https://www.philstar.com/business'),
    ('Manila Bulletin', 'https://mb.com.ph/'),
    ('The Manila Times', 'https://www.manilatimes.net/'),
    ('ABS-CBN', 'https://www.abs-cbn.com/news'),
    ('GMA News', 'https://www.gmanetwork.com/news/money/'),
    ('One News', 'https://www.onenews.ph/'),
    ('DZRH', 'https://dzrh.com.ph/'),
    ('BusinessWorld', 'https://bworldonline.com/'),
    ('BusinessMirror', 'https://businessmirror.com.ph/'),
    ('Panay News', 'https://www.panaynews.net/'),
    ('Mindanao Times', 'https://www.mindanaotimes.com.ph/'),
    ('Mindanao Daily News', 'https://mindanaodailynews.com/'),
]

def inspect(site):
    name, url = site
    row = {'name': name, 'url': url, 'checked_at': datetime.now(timezone.utc).isoformat()}
    try:
        with httpx.Client(timeout=15, follow_redirects=True, max_redirects=3, headers={'User-Agent': 'PesoLensBot/1.0 (+public-civic-tracker)'}) as client:
            response = client.get(url)
        row.update(status=response.status_code, final_url=str(response.url))
        response.raise_for_status()
        soup = BeautifulSoup(response.content, 'lxml')
        row['feeds'] = [{'url': urljoin(str(response.url), n.get('href')), 'title': n.get('title', '')} for n in soup.select('link[type*=rss],link[type*=atom]') if n.get('href')]
        row['feed_links'] = [{'url': urljoin(str(response.url), n['href']), 'title': n.get_text(' ', strip=True)} for n in soup.select('a[href]') if any(t in n['href'].lower() for t in ['/feed', '/rss'])][:12]
        row['logos'] = [{'url': urljoin(str(response.url), n.get('src') or n.get('data-src')), 'alt': n.get('alt', '')} for n in soup.select('img') if (n.get('src') or n.get('data-src')) and 'logo' in str(n).lower()][:8]
        row['icons'] = [urljoin(str(response.url), n['href']) for n in soup.select('link[rel]') if n.get('href') and 'icon' in ' '.join(n.get('rel', []))][:5]
        row['headings'] = [{'title': n.get_text(' ', strip=True), 'url': urljoin(str(response.url), a.get('href', ''))} for n in soup.select('h2,h3')[:10] if (a := n.find('a', href=True))]
        row['jsonld'] = [n.get_text()[:2500] for n in soup.select('script[type="application/ld+json"]')][:2]
    except Exception as error:
        row['error'] = type(error).__name__ + ': ' + str(error)[:160]
    return row

if __name__ == '__main__':
    results = list(ThreadPoolExecutor(max_workers=3).map(inspect, SITES))
    path = Path('outputs/pesolens-research/publisher-discovery.json')
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(results, indent=2, ensure_ascii=False), encoding='utf-8')
    print(json.dumps([{k: r[k] for k in ['name', 'status', 'feeds', 'feed_links', 'error'] if k in r} for r in results], indent=2))
