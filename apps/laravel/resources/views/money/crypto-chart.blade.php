@php $chart=\App\Services\CryptoChart::build($history['prices'],$hours); @endphp
@if($chart)
    <figure class="crypto-chart" data-chart-range="{{ $hours }}" @if($hours===24) hidden @endif>
        <figcaption>{{ $hours===24?'24 hours':'7 days' }} · USD per coin · {{ $chart['change']>=0?'+':'' }}{{ number_format($chart['change'],2) }}% across shown samples</figcaption>
        <svg viewBox="0 0 620 210" role="img" aria-labelledby="chart-title-{{ $coin['key'] }}-{{ $hours }} chart-desc-{{ $coin['key'] }}-{{ $hours }}">
            <title id="chart-title-{{ $coin['key'] }}-{{ $hours }}">{{ $coin['title'] }} {{ $hours===24?'24-hour':'seven-day' }} USD price history</title>
            <desc id="chart-desc-{{ $coin['key'] }}-{{ $hours }}">{{ count($chart['points']) }} provider observations. Range USD {{ number_format($chart['low'],6) }} to {{ number_format($chart['high'],6) }}. Vertical axis uses the displayed range and does not start at zero. Dates are Philippine time. Use the slider or observation table to inspect values.</desc>
            @foreach([18,97,176] as $y)<line x1="54" y1="{{ $y }}" x2="596" y2="{{ $y }}" class="chart-grid"/>@endforeach
            <text x="50" y="23" text-anchor="end">{{ number_format($chart['ceiling'],$coin['value']<2?4:0) }}</text>
            <text x="50" y="180" text-anchor="end">{{ number_format($chart['floor'],$coin['value']<2?4:0) }}</text>
            <text x="54" y="202">{{ $chart['start'] }}</text><text x="596" y="202" text-anchor="end">{{ $chart['end'] }}</text>
            <polyline points="{{ $chart['path'] }}" class="chart-price"/>
            <circle data-chart-marker cx="{{ $chart['points'][array_key_last($chart['points'])]['x'] }}" cy="{{ $chart['points'][array_key_last($chart['points'])]['y'] }}" r="4"/>
        </svg>
        <div class="chart-inspector" data-chart-controls hidden>
            <label>Inspect {{ $coin['symbol'] }} observations<input type="range" min="0" max="{{ count($chart['points'])-1 }}" value="{{ count($chart['points'])-1 }}" step="1" data-chart-slider></label>
            <output data-chart-output aria-live="polite"></output>
        </div>
        <script type="application/json" data-chart-points>{!! json_encode($chart['points'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
    </figure>
@endif
