"""Exercise every configured publisher with normal persistent request budgets."""
import argparse
import json
import sys
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'services/ingestion'))
from money import Fetcher
from expansion import NEWS_SOURCES, collect_news


def audit(cache, output):
    fetcher = Fetcher(cache); records = []
    try:
        collect_news(fetcher, records)
        publishers = []
        for source in NEWS_SOURCES:
            checks = [c for c in fetcher.checks if c['name'].startswith(source['name'] + ' ')]
            rows = [r for r in records if r.get('publisher') == source['name']]
            health = next((c for c in reversed(checks) if c['name'] == source['name'] + ' headlines'), None)
            publishers.append({'name':source['name'],'home':source['home'],'coverage':source['coverage'],
                'status':health['status'] if health else 'failed','headlines':len(rows),
                'transport':health.get('transport') if health else None,
                'checks':[{k:c[k] for k in ['url','status','checked_at','next_check_at','cached','transport','message'] if k in c} for c in checks]})
        report = {'audited_at':datetime.now(timezone.utc).isoformat(),'registered':len(publishers),
            'responding':sum(p['status']=='ok' for p in publishers),'headlines':sum(p['headlines'] for p in publishers),
            'crawl4ai_requests':fetcher.crawler.requests,'llamaparse_requests':fetcher.fallback.requests,'publishers':publishers,
            'scope':'All registered sources attempted. This registry is curated and does not represent all Philippine media.'}
        output.parent.mkdir(parents=True, exist_ok=True)
        output.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
        print(json.dumps({k:v for k,v in report.items() if k!='publishers'}))
    finally:
        fetcher.client.close();fetcher.crawler.close();fetcher.fallback.close()


if __name__ == '__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--cache',type=Path,default=ROOT/'apps/laravel/storage/app/private/money-cache')
    parser.add_argument('--output',type=Path,default=ROOT/'docs/source-audit.json')
    args=parser.parse_args();audit(args.cache,args.output)
