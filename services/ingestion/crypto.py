"""Original public API adapter; no upstream proprietary code is redistributed."""
import json
import math
import re
from datetime import datetime, timezone, timedelta

AGGREGATOR = 'https://crypto-data-aggregator.modelcontextprotocol.name/api/market/coins?type=top&limit=20'
COINS = {'bitcoin', 'ethereum', 'solana', 'tether', 'usd-coin'}
COINGECKO = 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&ids=bitcoin,ethereum,solana,tether,usd-coin&price_change_percentage=24h,7d'


def numeric(value, minimum=0, maximum=1e16):
    if isinstance(value, bool) or not isinstance(value, (float, int)) or not math.isfinite(value) or not minimum <= value <= maximum:
        raise ValueError('Invalid crypto numeric observation')
    return value


def parse_market(content, provider):
    data = json.loads(content)
    data = data.get('coins') if isinstance(data, dict) else data
    if not isinstance(data, list):
        raise ValueError('Crypto market response has no coin list')
    rows = {}; now = datetime.now(timezone.utc)
    for coin in data:
        if not isinstance(coin, dict) or coin.get('id') not in COINS:
            continue
        key = coin['id']
        if key in rows:
            raise ValueError('Duplicate crypto identifier')
        stamp = datetime.fromisoformat(coin.get('last_updated', '').replace('Z', '+00:00'))
        if not stamp.tzinfo or not now - timedelta(hours=6) <= stamp <= now + timedelta(minutes=5):
            raise ValueError('Crypto provider timestamp missing, stale or in the future')
        symbol = coin.get('symbol', '')
        title = coin.get('name', '')
        if not re.fullmatch('[A-Za-z0-9]{1,12}', symbol) or not isinstance(title,str) or not 1 <= len(title) <= 100:
            raise ValueError('Invalid crypto identity')
        rows[key] = {'kind':'crypto','key':key,'title':title,'symbol':symbol.upper(),
            'period':stamp.isoformat(),'provider_updated_at':stamp.isoformat(),
            'value':numeric(coin.get('current_price'),1e-10,1e9),'unit':'USD per coin',
            'market_cap_usd':numeric(coin.get('market_cap')),
            'volume_24h_usd':numeric(coin.get('total_volume')),
            'change_24h_percent':numeric(coin.get('price_change_percentage_24h'),-100,1e6),
            'change_7d_percent':None if coin.get('price_change_percentage_7d_in_currency') is None else numeric(coin['price_change_percentage_7d_in_currency'],-100,1e6),
            'rank':numeric(coin.get('market_cap_rank'),1,1000000),'provider':provider,
            'asset_url':'https://www.coingecko.com/en/coins/'+key,
            'basis':'Indicative aggregated USD market quote, not an executable Philippine exchange price. Provider timestamp retained; fees and spreads excluded.'}
    if set(rows) != COINS:
        raise ValueError('Core crypto coverage incomplete; previous quotes retained')
    return list(rows.values())


def collect_crypto(fetcher, records):
    for name, url in [('Crypto Data Aggregator', AGGREGATOR), ('CoinGecko direct fallback', COINGECKO)]:
        try:
            content = fetcher.get(name,url,True,ttl_seconds=3600)
            rows = parse_market(content,name)
            records.extend({**row,'source_name':name,'source_url':url} for row in rows)
            return
        except Exception as error:
            fetcher.invalid(name,error)
