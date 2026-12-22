"""Original public API adapter; no upstream proprietary code is redistributed."""
import json
import math
import re
from datetime import datetime, timezone, timedelta

AGGREGATOR = 'https://crypto-data-aggregator.modelcontextprotocol.name/api/market/coins?type=top&limit=20'
COINS = {'bitcoin', 'ethereum', 'solana', 'tether', 'usd-coin'}
COINGECKO = 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&ids=bitcoin,ethereum,solana,tether,usd-coin&price_change_percentage=24h,7d'
COINPAPRIKA = 'https://api.coinpaprika.com/v1/tickers?quotes=USD'
PAPRIKA_IDS = {'btc-bitcoin': 'bitcoin', 'eth-ethereum': 'ethereum', 'sol-solana': 'solana',
               'usdt-tether': 'tether', 'usdc-usd-coin': 'usd-coin'}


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
        for field in ['high_24h', 'low_24h', 'circulating_supply', 'total_supply', 'max_supply']:
            rows[key][field] = None if coin.get(field) is None else numeric(coin[field], 0, 1e18)
        if rows[key]['high_24h'] is not None and rows[key]['low_24h'] is not None and rows[key]['high_24h'] < rows[key]['low_24h']:
            raise ValueError('Crypto daily range is inverted')
    if set(rows) != COINS:
        raise ValueError('Core crypto coverage incomplete; previous quotes retained')
    return list(rows.values())


def parse_coinpaprika(content, provider):
    data = json.loads(content)
    if not isinstance(data, list) or len(data) > 10000:
        raise ValueError('CoinPaprika response must contain a bounded ticker list')
    normalized = []
    for coin in data:
        if not isinstance(coin, dict) or coin.get('id') not in PAPRIKA_IDS:
            continue
        quote = coin.get('quotes', {}).get('USD') if isinstance(coin.get('quotes'), dict) else None
        if not isinstance(quote, dict):
            raise ValueError('CoinPaprika USD quote missing')
        normalized.append({
            'id': PAPRIKA_IDS[coin['id']], 'name': coin.get('name'), 'symbol': coin.get('symbol'),
            'last_updated': coin.get('last_updated'), 'market_cap_rank': coin.get('rank'),
            'current_price': quote.get('price'), 'market_cap': quote.get('market_cap'),
            'total_volume': quote.get('volume_24h'), 'price_change_percentage_24h': quote.get('percent_change_24h'),
            'price_change_percentage_7d_in_currency': quote.get('percent_change_7d'),
            **{field: coin.get(field) for field in ('circulating_supply', 'total_supply', 'max_supply')},
        })
    rows = parse_market(json.dumps(normalized), provider)
    ids = {value: key for key, value in PAPRIKA_IDS.items()}
    return [{**row, 'asset_url': 'https://coinpaprika.com/coin/' + ids[row['key']] + '/'} for row in rows]


def collect_crypto(fetcher, records):
    for name, url, parser in [('Crypto Data Aggregator', AGGREGATOR, parse_market),
            ('CoinGecko direct fallback', COINGECKO, parse_market),
            ('CoinPaprika public fallback', COINPAPRIKA, parse_coinpaprika)]:
        try:
            content = fetcher.get(name,url,True,ttl_seconds=3000)
            rows = parser(content,name)
            records.extend({**row,'source_name':name,'source_url':url} for row in rows)
            break
        except Exception as error:
            fetcher.invalid(name,error)
    for key in sorted(COINS):
        for provider, base in [('Crypto Data Aggregator', 'https://crypto-data-aggregator.modelcontextprotocol.name/api/market/history/'),
                ('CoinGecko direct fallback', 'https://api.coingecko.com/api/v3/coins/')]:
            url = base + key + ('?days=7' if provider == 'Crypto Data Aggregator' else '/market_chart?vs_currency=usd&days=7')
            name = provider + ' history ' + key
            try:
                content = fetcher.get(name, url, True, ttl_seconds=3000)
                records.append({**parse_history(content, key, provider), 'source_name': name, 'source_url': url})
                break
            except Exception as error:
                fetcher.invalid(name, error)


def parse_history(content, key, provider):
    data = json.loads(content)
    prices = data.get('prices') if isinstance(data, dict) else None
    if key not in COINS or not isinstance(prices, list) or not 48 <= len(prices) <= 2000:
        raise ValueError('Crypto history must contain a bounded seven-day price series')
    now = datetime.now(timezone.utc); points = []; previous = None
    for point in prices:
        if not isinstance(point, list) or len(point) != 2:
            raise ValueError('Invalid crypto history point')
        milliseconds = numeric(point[0], 1, 1e14)
        stamp = datetime.fromtimestamp(milliseconds / 1000, timezone.utc)
        price = numeric(point[1], 1e-10, 1e9)
        if not now - timedelta(days=8) <= stamp <= now + timedelta(minutes=5):
            raise ValueError('Crypto history timestamp outside seven-day window')
        if previous and (stamp <= previous or stamp - previous > timedelta(hours=6)):
            raise ValueError('Crypto history is unordered, duplicated or has a large gap')
        points.append([milliseconds, price]); previous = stamp
    start = datetime.fromtimestamp(points[0][0] / 1000, timezone.utc)
    if previous < now - timedelta(hours=6) or previous - start < timedelta(days=6):
        raise ValueError('Crypto history stale or incomplete; previous chart retained')
    return {'kind': 'crypto_history', 'key': key, 'title': key + ' USD price history',
        'period': 'rolling-7d', 'currency': 'USD', 'prices': points, 'provider': provider,
        'provider_updated_at': previous.isoformat(), 'starts_at': start.isoformat(),
        'basis': 'Seven-day aggregated USD price samples at provider timestamps. Lines join observations; no missing values are fabricated.'}
