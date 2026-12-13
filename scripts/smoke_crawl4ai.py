"""Check the real cloud key and a publisher parser without touching app data."""
from pathlib import Path
import json
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'services/ingestion'))
from crawl4ai_client import CloudCrawler, CrawlError
from expansion import parse_listing


def main():
    crawler = CloudCrawler()
    try:
        url = 'https://www.dzrh.com.ph/'
        hosts = {'www.dzrh.com.ph', 'dzrh.com.ph'}
        page = crawler.get(url, hosts)
        rows = parse_listing(page.content, page.final_url, hosts)
        if not rows:
            raise ValueError('Publisher page returned no money headlines')
        summary = {'source': url, 'final_url': page.final_url, 'engine': page.engine,
                   'html_bytes': len(page.content), 'headlines': len(rows),
                   'requests': crawler.requests, 'credits': crawler.credits}
        print(json.dumps(summary))
        return 0
    except (CrawlError, ValueError):
        print('Crawl4AI smoke check failed: verify the read key, account credits and publisher availability.', file=sys.stderr)
        return 1
    finally:
        crawler.close()


if __name__ == '__main__':
    raise SystemExit(main())
