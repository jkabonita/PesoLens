<section id="fuel" class="money-section"><div class="money-heading"><div><span class="eyebrow">05 / AT THE PUMP</span><h2>The latest report we've verified.</h2><p>DOE oil-monitor changes are historical adjustments. News forecasts appear separately below.</p></div><a class="text-link" href="https://doe.gov.ph/data-and-prices/liquid-fuels/oil-monitor" target="_blank" rel="noopener">DOE oil monitor ↗</a></div>
<div class="fuel-grid">
@foreach($fuel as $item)
    @php($down=($item['value']??$item['value_min'])<0)
    <article class="fuel-card">
        <span class="fuel-icon" aria-hidden="true">{{ $down?'↘':'↗' }}</span>
        <h3>{{ $item['title'] }}</h3>
        <strong @class(['fuel-range'=>isset($item['value_min'])])>{{ \App\Services\FuelChange::label($item) }}<small>/ liter</small></strong>
        <span class="period-pill">{{ $down?'Rollback':'Increase' }} · Report {{ $item['period'] }}</span>
        <p>{{ $item['conditions'] }}</p>
        @if(\Carbon\Carbon::parse($item['period'])->lt(now()->subDays(8)))<p class="data-warning">Older source report · a newer movement may have occurred.</p>@endif
        <a class="source-foot" href="{{ $item['source_url'] }}" target="_blank" rel="noopener">Open original DOE report ↗</a>
    </article>
@endforeach
</div>
<details class="history-disclosure"><summary>See verified fuel adjustment history</summary><div class="table-wrap"><table><thead><tr><th>Report date</th><th>Product</th><th>Change / liter</th><th>Source</th></tr></thead><tbody>
@foreach($fuel_history as $r)<tr><td>{{ $r['period'] }}</td><td>{{ $r['title'] }}</td><td>{{ \App\Services\FuelChange::label($r) }}</td><td><a href="{{ $r['source_url'] }}" target="_blank" rel="noopener">DOE ↗</a></td></tr>@endforeach
</tbody></table></div></details>
<div class="savings-heading"><h2>Reported adjustments from the news desk.</h2><p>Confirmed announcements need an explicit effective date and all three product amounts. Forecasts stay in the headlines below. No grade-specific RON 91/95 values are inferred.</p></div><div class="fuel-grid">@forelse($fuel_news as $item)<article class="fuel-card"><h3>{{ $item['title'] }}</h3><strong>{{ $item['value']<0?'−':'+' }}₱{{ number_format(abs($item['value']),2) }}<small>/liter</small></strong><span class="period-pill">Effective {{ $item['effective_date'] }}</span><p>{{ $item['conditions'] }}</p><a href="{{ $item['source_url'] }}" target="_blank" rel="noopener">{{ $item['source_name'] }} ↗</a></article>@empty<p>No newly confirmed three-product announcement passed the date and evidence checks. Forecast headlines remain available below; the older DOE series is clearly dated above.</p>@endforelse</div><div class="savings-heading"><h2>Energy in the headlines.</h2><p>Checked every three hours. Forecasts are reports, not implemented price movements.</p></div><div class="news-grid">@foreach($news->whereIn('category',['energy','fuel'])->take(12) as $story)@include('money.news-card')@endforeach</div><p><a href="/news">All money headlines ↗</a></p></section>