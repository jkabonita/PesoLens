@extends('layouts.portal')
@section('content')
@php
    $lastCheck=$sources->max('checked_at');
    $monthly=$economy_history->whereIn('key',['inflation','unemployment','international-reserves'])->groupBy('key')
        ->map(fn($rows)=>$rows->unique('period')->take(36)->reverse()->values()->map(fn($record)=>\Illuminate\Support\Arr::only($record,['period','value'])));
    $year=$enacted['fiscal_year']??null;
@endphp
<div class="overview-title">
    <h1>Philippine money overview</h1>
    <a href="/sources">@include('partials.icon',['name'=>'shield']) {{ $lastCheck ? 'Latest source check '.\Carbon\Carbon::parse($lastCheck)->timezone('Asia/Manila')->format('M j, Y · g:i A').' PHT' : 'Source checks' }}</a>
</div>
<section class="civic-cover" aria-labelledby="national-budget">
    @include('partials.landscape')
    <div>
        <div class="cover-line"><h2 id="national-budget">National budget {{ $year }}</h2>@if($enacted)<span>Enacted</span>@endif</div>
        <strong>{{ $enacted ? '₱'.number_format($enacted['value']/1e12,3) : 'Pending' }} @if($enacted)<small>trillion</small>@endif</strong>
        <p>See how the Philippines allocates public funds across education, health and other priorities.</p>
        <div class="cover-actions"><a href="/budgets">Explore budget @include('partials.icon',['name'=>'arrow'])</a>
        @if($enacted)<a href="{{ $enacted['source_url'] }}" target="_blank" rel="noopener">DBM source @include('partials.icon',['name'=>'up-right'])</a>@endif</div>
    </div>
</section>
<section class="pulse" aria-label="Economic indicators">
    @foreach([['inflation','Inflation rate','chart','economy','PSA via BSP',1],['USD','US dollar to peso','exchange','exchange','BSP',4],['unemployment','Unemployment','briefcase','economy','PSA via BSP',2],['gdp-growth','Real GDP growth','layers','economy','PSA via BSP',1]] as [$key,$label,$icon,$path,$provider,$precision])
    @php
        $row=$key==='USD'?$usd:$economy->firstWhere('key',$key);
        $period = $row['period']??'';
        $period = preg_match('/^\d{4}-\d\d-\d\d$/',$period) ? \Carbon\Carbon::parse($period)->format($key==='USD'?'M j, Y':'M Y') : str_replace('-Q1-Q3',' Q1–Q3',$period);
    @endphp
    <a class="pulse-item" href="/{{ $path }}">
        <span><i>@include('partials.icon',['name'=>$icon])</i>{{ $label }}@include('partials.icon',['name'=>'up-right'])</span>
        <strong>{{ $row ? ($key==='USD'?'₱':'').number_format($row['value'],$precision).($key==='USD'?'':'%') : 'Unavailable' }}</strong>
        <small>{{ $period ? $provider.' · '.$period : 'Awaiting data' }}</small>
    </a>
    @endforeach
</section>
<div class="data-grid">
    <section class="data-panel">
        <div class="data-heading"><h2>Budget by sector</h2><a href="/budgets">View all @include('partials.icon',['name'=>'arrow'])</a></div>
        <p>Top priorities in the {{ $year }} enacted budget</p>
        @include('partials.allocations',['rows'=>$sectors->take(5)])
    </section>
    <section class="data-panel" id="trends" aria-label="Monthly economic trends">
        <div class="data-heading"><h2>Economic trends</h2><div class="ranges" role="group" aria-label="Chart period">@foreach([6=>'6M',12=>'1Y',36=>'3Y'] as $length=>$label)<button type="button" data-range="{{ $length }}" aria-pressed="{{ $length===12?'true':'false' }}">{{ $label }}</button>@endforeach</div></div>
        @if($monthly->isNotEmpty())
        <select id="trend-series" aria-label="Select indicator">@foreach(['inflation'=>'Headline inflation','unemployment'=>'Unemployment rate','international-reserves'=>'International reserves'] as $key=>$name)@if(isset($monthly[$key]))<option value="{{ $key }}">{{ $name }}</option>@endif @endforeach</select>
        <div class="chart-value" aria-live="polite"><strong id="point-value"></strong><span id="point-date"></span></div>
        <svg id="trend-chart" role="img" aria-label="Historical observations" height="158" width="100%"></svg>
        <input type="range" id="trend-index" min="0" value="0" max="0" aria-label="Inspect month on chart">
        <script type="application/json" id="series-data">@json($monthly)</script>
        @else<p>Monthly indicators will appear after a successful update.</p>@endif
        <a class="chart-source" href="/economy">BSP & PSA · See series and sources @include('partials.icon',['name'=>'up-right'])</a>
    </section>
</div>
<section class="tool-shelf"><h2>Everyday tools</h2><div>
    @foreach([['taxes','calculator','Take-home pay','Estimate your monthly pay after deductions.'],['wages','wallet','Regional wages','Compare daily wages and household costs.'],['banks','card','Bank fees','Compare InstaPay and PESONet fees.'],['exchange','exchange','Currency converter','Convert using BSP reference rates.'],['global','exchange','Global money links','Track currencies and Philippine connections abroad.']] as [$path,$icon,$title,$copy])
    <a href="/{{ $path }}">@include('partials.icon',['name'=>$icon])<h3>{{ $title }}</h3><p>{{ $copy }}</p></a>
    @endforeach
</div></section>
<section class="latest-stories"><div class="data-heading"><h2>Money headlines</h2><a href="/news">All headlines @include('partials.icon',['name'=>'arrow'])</a></div>
<div class="news-grid">@forelse($news->unique('publisher')->take(3) as $story)@include('money.news-card')@empty<p>Waiting for publisher reports.</p>@endforelse</div></section>
@endsection
