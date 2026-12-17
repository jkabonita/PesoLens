<section id="global" class="money-section global-section">
    <div class="money-heading">
        <div>
            <span class="eyebrow">PHILIPPINES ↔ THE WORLD</span>
            <h2>Money moves across borders.</h2>
            <p>See the currencies and stories that connect Philippine households, workers and businesses to the rest of the world.</p>
        </div>
        <a class="text-link" href="/exchange">Open the converter ↗</a>
    </div>
    <div class="global-callout">
        <div><span class="card-kicker">WHY THIS MATTERS</span><h3>A peso decision can start in Manila and end in another currency.</h3><p>Use the dated BSP reference rates as a comparison point for salary, travel, tuition, imports and family support. Actual providers add their own spread and fees.</p></div>
        <div class="global-callout-mark" aria-hidden="true">↔</div>
    </div>
    <div class="money-heading global-subheading"><div><span class="eyebrow">REFERENCE CURRENCIES</span><h3>Common Philippine connections</h3></div><small>BSP bulletin · {{ $fx_date ?? 'date unavailable' }}</small></div>
    <div class="global-currency-grid">
        @forelse($global_fx as $item)
            <article class="global-currency panel">
                <div class="global-currency-top"><span class="currency-code">{{ $item['key'] }}</span><span class="period-pill">₱ / 1 {{ $item['key'] }}</span></div>
                <strong>₱{{ number_format($item['value'], 4) }}</strong>
                <span>{{ ucwords(strtolower($item['country'] ?? 'Reference market')) }}</span>
                <a href="{{ $item['source_url'] ?? 'https://www.bsp.gov.ph/Statistics/RERB/RERB.xlsx' }}" target="_blank" rel="noopener">Open source ↗</a>
            </article>
        @empty
            <article class="panel"><h3>Currency data is updating</h3><p>Return after the next BSP bulletin check.</p></article>
        @endforelse
    </div>
    <div class="money-heading global-subheading"><div><span class="eyebrow">CROSS-BORDER MONEY WATCH</span><h3>Philippine links in the news</h3><p>Publisher headlines are grouped here when they mention overseas work, remittances, foreign partners or global markets.</p></div><a class="text-link" href="/news">All headlines ↗</a></div>
    <div class="news-grid">
        @forelse($global_news as $story)
            @include('money.news-card')
        @empty
            <article class="panel"><h3>No matching headlines yet</h3><p>The next publisher refresh will add new cross-border stories.</p></article>
        @endforelse
    </div>
</section>
