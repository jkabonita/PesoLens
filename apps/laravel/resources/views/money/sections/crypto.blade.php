<section class="money-section">
    <span class="eyebrow">CRYPTO MARKET WATCH</span>
    <h1 class="page-title">Digital assets.<br><em>Clearer context.</em></h1>
    <p class="page-lead">Bitcoin, Ethereum, Solana and major dollar stablecoins. Indicative USD market quotes checked hourly, with the provider's update time shown for every asset.</p>
    <div class="crypto-grid">
        @foreach($crypto as $coin)
            @php $history=$crypto_history->get($coin['key']); @endphp
            <article class="crypto-asset" data-crypto-asset="{{ $coin['key'] }}">
                <div class="crypto-asset-heading"><div><span class="eyebrow">{{ $coin['symbol'] }} · Rank {{ $coin['rank'] }}</span><h2>{{ $coin['title'] }}</h2></div><strong>USD {{ number_format($coin['value'],$coin['value']<2?6:2) }}</strong></div>
                <p class="small-print">{{ ['bitcoin'=>'Bitcoin uses proof of work. Its market price can change sharply; the network does not maintain a currency peg.','ethereum'=>'Ethereum supports smart contracts and uses proof of stake. Market price and network transaction fees are separate measures.','solana'=>'Solana supports smart contracts and uses proof of stake. Network activity does not guarantee a market return.','tether'=>'USDT aims to track the US dollar. Market price, issuer reserves and redemption eligibility are different measures.','usd-coin'=>'USDC aims to track the US dollar. Market price can move away from the peg; redemption terms depend on issuer eligibility.'][$coin['key']] }}</p>
                @if($history)
                    <div class="segmented" data-chart-switch hidden aria-label="{{ $coin['title'] }} history range"><button type="button" data-chart-hours="24" aria-pressed="false">24 hours</button><button type="button" data-chart-hours="168" aria-pressed="true">7 days</button></div>
                    @include('money.crypto-chart',['hours'=>24])
                    @include('money.crypto-chart',['hours'=>168])
                    <p class="small-print">{{ $history['provider'] }} · History through {{ \Carbon\Carbon::parse($history['provider_updated_at'])->timezone('Asia/Manila')->format('M j, Y · g:i A') }} PHT. {{ $history['stale']?'Retained history · stale.':'Recent history.' }} {{ $history['source_status']!=='ok'?'Source unavailable; last validated chart retained.':'' }} Vertical scale follows this asset's range.</p>
                    <details class="crypto-observations"><summary>Price observations and exact values</summary><div class="table-wrap"><table><thead><tr><th>Observation (PHT)</th><th>Price (USD)</th></tr></thead><tbody>@foreach(array_reverse($history['prices']) as $point)<tr><td>{{ \Carbon\Carbon::createFromTimestampMs($point[0],'Asia/Manila')->format('M j, Y · g:i A') }}</td><td>{{ number_format($point[1],6) }}</td></tr>@endforeach</tbody></table></div></details>
                @else
                    <p class="small-print">Validated history is unavailable. The next hourly refresh will retry; a graph requires real provider observations.</p>
                @endif
                <dl class="crypto-facts">
                    <div><dt>24h low / high</dt><dd>{{ isset($coin['low_24h'],$coin['high_24h'])?'USD '.number_format($coin['low_24h'],$coin['value']<2?6:2).' / '.number_format($coin['high_24h'],$coin['value']<2?6:2):'Unavailable' }}</dd></div>
                    <div><dt>Circulating supply</dt><dd>{{ isset($coin['circulating_supply'])?number_format($coin['circulating_supply'],0).' '.$coin['symbol']:'Unavailable' }}</dd></div>
                    <div><dt>Maximum supply</dt><dd>{{ isset($coin['max_supply'])?number_format($coin['max_supply'],0).' '.$coin['symbol']:'Not supplied by provider' }}</dd></div>
                </dl>
                <p class="small-print">Quote updated {{ \Carbon\Carbon::parse($coin['provider_updated_at'])->timezone('Asia/Manila')->format('M j, Y · g:i A') }} PHT · {{ $coin['stale']?'Stale quote':'Recent quote' }}. <a href="{{ $coin['asset_url'] }}" target="_blank" rel="noopener">Market profile and methodology</a></p>
            </article>
        @endforeach
    </div>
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
    <p class="small-print">Market data via <a href="https://crypto-data-aggregator.modelcontextprotocol.name" target="_blank" rel="noopener">Crypto Data Aggregator</a>, with <a href="https://www.coingecko.com/" target="_blank" rel="noopener">CoinGecko</a> as the direct fallback and <a href="https://coinpaprika.com/" target="_blank" rel="noopener">CoinPaprika</a> as an independent quote fallback. History retains its own provider and timestamp. Quotes exclude exchange fees and spreads. USD stablecoins can trade above or below one dollar. Source outages retain the last verified quote; quotes older than two hours are marked stale. Scheduled checks may be delayed.</p>
    <p class="small-print">Network and issuer references: <a href="https://bitcoin.org/en/how-it-works" target="_blank" rel="noopener">Bitcoin</a>, <a href="https://ethereum.org/en/developers/docs/consensus-mechanisms/pos/" target="_blank" rel="noopener">Ethereum</a>, <a href="https://solana.com/docs" target="_blank" rel="noopener">Solana</a>, <a href="https://tether.to/en/transparency/" target="_blank" rel="noopener">Tether</a>, <a href="https://www.circle.com/transparency" target="_blank" rel="noopener">Circle</a>. Publisher reporting and issuer disclosures retain their own claims and dates.</p>
    @if($crypto_news->isNotEmpty())
        <h2>Philippine crypto headlines</h2>
        <div class="news-grid">@foreach($crypto_news as $story)@include('money.news-card')@endforeach</div>
    @endif
</section>
<script src="{{ asset('assets/crypto.js') }}?v=1" defer></script>
