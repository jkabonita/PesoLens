<section class="money-section">
    <span class="eyebrow">CRYPTO MARKET WATCH</span>
    <h1 class="page-title">Digital assets.<br><em>Clearer context.</em></h1>
    <p class="page-lead">Bitcoin, Ethereum, Solana and major dollar stablecoins. Indicative USD market quotes checked hourly, with the provider's update time shown for every asset.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Asset</th><th>Price (USD)</th><th>24 hours</th><th>7 days</th><th>Market cap (USD)</th><th>24h volume (USD)</th><th>Provider update (PHT)</th></tr></thead>
            <tbody>
                @forelse($crypto as $coin)
                    <tr>
                        <td><a href="{{ $coin['asset_url'] }}" target="_blank" rel="noopener">{{ $coin['title'] }}</a><small>{{ $coin['symbol'] }} · Rank {{ $coin['rank'] }}</small></td>
                        <td>USD {{ number_format($coin['value'], $coin['value'] < 2 ? 6 : 2) }}<small>{{ $coin['stale'] ? 'Last verified quote · stale' : 'Recent provider quote' }}</small></td>
                        <td>{{ $coin['change_24h_percent'] > 0 ? '+' : '' }}{{ number_format($coin['change_24h_percent'], 2) }}%</td>
                        <td>{{ isset($coin['change_7d_percent']) ? number_format($coin['change_7d_percent'], 2).'%' : 'Unavailable' }}</td>
                        <td>USD {{ number_format($coin['market_cap_usd'], 0) }}</td>
                        <td>USD {{ number_format($coin['volume_24h_usd'], 0) }}</td>
                        <td><time datetime="{{ $coin['provider_updated_at'] }}">{{ \Carbon\Carbon::parse($coin['provider_updated_at'])->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</time><small>{{ $coin['provider'] }} · {{ $coin['source_status'] === 'ok' ? 'Source checked' : 'Source unavailable; retained quote' }}</small></td>
                    </tr>
                @empty
                    <tr><td colspan="7">No validated crypto quotes are available yet. View <a href="/sources">source status</a>.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="small-print">Market data via <a href="https://crypto-data-aggregator.modelcontextprotocol.name" target="_blank" rel="noopener">Crypto Data Aggregator</a>, with <a href="https://www.coingecko.com/" target="_blank" rel="noopener">CoinGecko</a> as the direct fallback. Quotes exclude exchange fees and spreads. USD stablecoins can trade above or below one dollar. Source outages retain the last verified quote; quotes older than two hours are marked stale. Scheduled checks may be delayed.</p>
    @if($crypto_news->isNotEmpty())
        <h2>Philippine crypto headlines</h2>
        <div class="news-grid">@foreach($crypto_news as $story)@include('money.news-card')@endforeach</div>
    @endif
</section>
