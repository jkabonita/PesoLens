@extends('layouts.portal')
@section('content')
@php
    $lastCheck=$sources->max('checked_at');
    $monthly=$economy_history->whereIn('key',['inflation','unemployment','international-reserves'])->groupBy('key')
        ->map(fn($rows)=>$rows->unique('period')->take(36)->reverse()->values()->map(fn($record)=>\Illuminate\Support\Arr::only($record,['period','value'])));
    $year=$enacted['fiscal_year']??null;
@endphp
<section class="welcome-hero" aria-labelledby="welcome-heading"><div class="welcome-copy">
    <span class="welcome-eyebrow"><span aria-hidden="true"></span> PHILIPPINE MONEY, MADE CLEARER</span>
    <h1 id="welcome-heading">Big numbers.<br><em>Everyday decisions.</em></h1>
    <p>From your next paycheck to the national budget. Understand what the numbers mean for you, with free tools and sources you can check.</p>
    <div class="welcome-actions"><a class="welcome-primary" href="#everyday-tools">Find your money tool @include('partials.icon',['name'=>'arrow'])</a><a href="/economy">Explore the economy @include('partials.icon',['name'=>'up-right'])</a></div>
    <div class="welcome-note">@include('partials.icon',['name'=>'shield']) Free to explore <span aria-hidden="true">·</span> No account needed <span aria-hidden="true">·</span> Sources included</div>
</div><div class="welcome-visual">
    <div class="visual-caption"><span>YOUR MONEY, IN CONTEXT</span><span aria-hidden="true">↗</span></div>
    <div class="peso-orbit" aria-hidden="true"><span>₱</span><i></i><i></i></div>
    <a class="welcome-rate" href="/exchange"><div><span class="rate-symbol" aria-hidden="true">$ → ₱</span><span>BSP reference rate<small>{{ $usd ? 'Bulletin · '.$usd['period'] : 'Awaiting a verified bulletin' }}</small></span>@include('partials.icon',['name'=>'up-right'])</div><strong>{{ $usd ? '₱'.number_format($usd['value'],4) : 'Unavailable' }}<small>for 1 US dollar</small></strong><p>Reference rate only. Your bank or provider may quote a different rate.</p></a>
    <span class="visual-footnote">Less guesswork. More understanding.</span>
</div></section>
<div class="public-source-strip"><span>Built on public records from</span><span>BSP</span><span>PSA</span><span>NWPC</span><span>DBM</span><a href="/sources">Meet our sources @include('partials.icon',['name'=>'arrow'])</a></div>
<section class="public-tools" id="everyday-tools" aria-labelledby="tools-heading"><div class="public-section-heading"><div><span class="eyebrow">START WITH YOUR EVERYDAY</span><h2 id="tools-heading">What’s on your mind?</h2></div><p>A little clarity for your next money decision.</p></div><div class="public-tool-grid">
@foreach([['taxes','calculator','01','What will I take home?','Estimate your pay after tax and employee contributions.','Calculate my pay'],['wages','wallet','02','How far can my wage go?','Compare regional minimum wages and basic household needs.','Explore regional wages'],['banks','card','03','Can I save on transfers?','Compare bank and wallet fees, limits and conditions.','Compare fees'],['exchange','exchange','04','How much is my currency?','Convert currencies with dated BSP reference rates.','Convert currency']] as [$path,$icon,$number,$title,$copy,$action])
<a class="public-tool" href="/{{ $path }}"><div><span class="public-tool-icon">@include('partials.icon',['name'=>$icon])</span><span class="public-tool-number">{{ $number }}</span></div><h3>{{ $title }}</h3><p>{{ $copy }}</p><span class="public-tool-action">{{ $action }} @include('partials.icon',['name'=>'arrow'])</span></a>
@endforeach
</div></section>
<div class="public-section-heading overview-title"><div><span class="eyebrow">THE BIGGER PICTURE</span><h2>Philippine money overview</h2></div><a href="/sources">@include('partials.icon',['name'=>'shield']) {{ $lastCheck ? 'Source check · '.\Carbon\Carbon::parse($lastCheck)->timezone('Asia/Manila')->format('M j, Y').' PHT' : 'See source checks' }}</a></div>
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
<section class="tool-shelf"><h2>Keep exploring</h2><div>
    @foreach([['fuel','fuel','At the pump','Understand announced fuel price changes.'],['global','exchange','Across borders','Explore currencies and Philippine connections abroad.'],['crypto','coin','Digital assets','See market snapshots and understand the risks.'],['news','news','In the headlines','Read money stories at the original publisher.']] as [$path,$icon,$title,$copy])
    <a href="/{{ $path }}">@include('partials.icon',['name'=>$icon])<h3>{{ $title }}</h3><p>{{ $copy }}</p></a>
    @endforeach
</div></section>
<section class="latest-stories"><div class="data-heading"><h2>Money headlines</h2><a href="/news">All headlines @include('partials.icon',['name'=>'arrow'])</a></div>
<div class="news-grid">@forelse($news->unique('publisher')->take(3) as $story)@include('money.news-card')@empty<p>Waiting for publisher reports.</p>@endforelse</div></section>
<section class="public-trust"><div><span class="eyebrow">CLARITY STARTS WITH THE SOURCE</span><h2>You deserve to know<br>where a number comes from.</h2><p>We keep the source and reference period with each figure, explain the assumptions, and flag unavailable or older data. Explore the evidence at your own pace.</p><a class="welcome-primary" href="/sources">How we check our sources @include('partials.icon',['name'=>'arrow'])</a></div><ol><li><span>01</span><div><h3>Traceable information</h3><p>Follow the link back to the original agency or publisher.</p></div></li><li><span>02</span><div><h3>Dates that mean something</h3><p>A source check and a new release are different. We show the context.</p></div></li><li><span>03</span><div><h3>Tools with clear limits</h3><p>Estimates explain their basis, so you can make an informed decision.</p></div></li></ol></section>
@endsection
