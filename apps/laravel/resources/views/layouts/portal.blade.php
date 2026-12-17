<!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#153e35">
<meta name="description" content="Explore the Philippine national budget, compare regional wages and bank fees, and find dated answers from public records.">
<title>{{ isset($pageTitle) ? $pageTitle.' · PesoLens' : 'PesoLens · Philippine public finance and everyday money' }}</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('assets/lens.svg') }}">
<link rel="preload" href="{{ asset('assets/manrope-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('assets/dashboard.css') }}?v=5"><link rel="stylesheet" href="{{ asset('assets/money.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('assets/portal.css') }}?v=4"><link rel="stylesheet" href="{{ asset('assets/experience.css') }}?v=1">
@stack('styles')
<link rel="stylesheet" href="{{ asset('assets/civic.css') }}?v=3">
<script src="{{ asset('assets/civic.js') }}?v=2" defer></script>
<script src="{{ asset('assets/dashboard.js') }}?v=4" defer></script><script src="{{ asset('assets/money.js') }}?v=2" defer></script>
</head><body class="money-page experience {{ $bodyClass ?? '' }}">
@php
    $navigation = [
        'budgets'=>['Public budgets','bank'], 'economy'=>['Economy','chart'], 'global'=>['Global links','exchange'], 'news'=>['Money headlines','news'],
        'wages'=>['Wages & living','wallet'], 'taxes'=>['Take-home pay','calculator'], 'exchange'=>['Exchange rates','exchange'],
        'banks'=>['Banks & wallets','card'], 'fuel'=>['Fuel watch','fuel'], 'crypto'=>['Crypto','coin'],
    ];
@endphp
<a class="skip-link" href="#main-content">Skip to content</a>
<aside class="app-sidebar" aria-label="PesoLens navigation">
    <a class="brand sidebar-brand" href="/" aria-label="PesoLens home"><img src="/assets/lens.svg" width="36" height="36" alt=""><span>Peso<span>Lens</span></span></a>
    <a class="sidebar-home" href="/" @if(request()->is('/')) aria-current="page" @endif>@include('partials.icon',['name'=>'grid']) Overview</a>
    <nav aria-label="Main navigation">
        @foreach($navigation as $path=>[$label,$icon])
            @if($path==='budgets' || $path==='wages')<span class="nav-group-label">{{ $path==='budgets' ? 'Public money' : 'Everyday money' }}</span>@endif
            <a href="/{{ $path }}" @if(request()->is($path)) aria-current="page" @endif>@include('partials.icon',['name'=>$icon])<span>{{ $label }}</span></a>
        @endforeach
    </nav>
    <div class="sidebar-utilities"><span class="nav-group-label">Resources</span>
        <a href="/sources" @if(request()->is('sources')) aria-current="page" @endif>@include('partials.icon',['name'=>'shield'])Sources & freshness</a>
        <a href="/about" @if(request()->is('about')) aria-current="page" @endif>@include('partials.icon',['name'=>'info'])About PesoLens</a>
    </div>
    <div class="local-clock"><span class="ph-flag" aria-hidden="true"></span><span>Philippines<small id="manila-time">Asia / Manila</small></span></div>
</aside>
<div class="workspace"><header class="site-header"><div class="nav-shell">
<a class="brand compact-brand" href="/" aria-label="PesoLens overview"><img src="/assets/lens.svg" width="31" height="31" alt=""><span>Peso<span>Lens</span></span></a>
<button class="search-launch" type="button" data-search-open aria-label="Search tools and topics" aria-haspopup="dialog">@include('partials.icon',['name'=>'search'])<span>Search tools and topics</span><kbd>Ctrl K</kbd></button>
<div class="nav-actions"><a class="location-pill" href="/location">@include('partials.icon',['name'=>'pin'])<span data-location-pill>Choose region</span></a><button class="motion-toggle" type="button" aria-pressed="false" aria-label="Pause decorative motion"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="pause-icon" d="M9 5v14M15 5v14"/><path class="play-icon" d="m8 5 11 7-11 7Z"/></svg></button><button type="button" class="ask-open" aria-label="Ask PesoLens" data-ask aria-haspopup="dialog">@include('partials.icon',['name'=>'spark'])<span>Ask PesoLens</span></button><button type="button" class="menu-toggle" aria-expanded="false" aria-controls="mobile-nav" aria-label="Open navigation"><span></span><span></span></button></div>
</div><nav id="mobile-nav" class="mobile-nav" aria-label="Mobile navigation" hidden><a href="/">Overview</a>@foreach($navigation as $path=>[$label,$icon])<a href="/{{ $path }}" @if(request()->is($path)) aria-current="page" @endif>@include('partials.icon',['name'=>$icon]){{ $label }}</a>@endforeach<a href="/sources">Sources & freshness</a><a href="/location">Your region</a><a href="/about">About PesoLens</a></nav></header>
<main id="main-content">@yield('content')@unless(request()->is('about', 'sources', '/'))@include('partials.section-context')@endunless</main>
<footer class="money-footer"><div><a class="brand" href="/">Peso<span class="brand-light">Lens.</span></a><p>Independent Philippine money dashboard.<br><small>No agency or bank endorsement.</small></p></div><div class="footer-links"><a href="/about">About PesoLens</a><a href="/sources">Sources & methods</a><a href="/exports/money.csv">Money data CSV ↓</a><a href="/exports/regional-data.csv">Regional data CSV ↓</a><a href="/api/v1/money">Public data API ↗</a></div></footer></div>
@include('partials.ask')
<dialog class="command-dialog" id="topic-search" aria-labelledby="search-heading"><div class="command-header">@include('partials.icon',['name'=>'search'])<label class="visually-hidden" for="topic-query" id="search-heading">Search tools and topics</label><input id="topic-query" type="search" placeholder="What would you like to explore?" autocomplete="off"><button type="button" data-search-close aria-label="Close search">Esc</button></div><p class="command-hint">JUMP TO A TOOL OR TOPIC</p><div class="command-results"><a href="/" data-search-result data-keywords="home dashboard overview">@include('partials.icon',['name'=>'grid'])<span><strong>Overview</strong><small>Your Philippine money dashboard</small></span><span>↗</span></a>@foreach($navigation as $path=>[$label,$icon])<a href="/{{ $path }}" data-search-result data-keywords="{{ $label }} {{ ['wages'=>'salary sahod sweldo region minimum household food cost','economy'=>'GDP CPI inflation prices','exchange'=>'currency dollar USD conversion FX','global'=>'OFW remittance overseas global currencies international Japan Singapore United States','budgets'=>'government spending national appropriations','banks'=>'InstaPay PESONet GCash Maya BDO BPI fees savings interest transfer','fuel'=>'gasoline diesel oil prices','news'=>'headlines publishers reporting','crypto'=>'bitcoin ethereum solana digital assets stablecoins market prices','taxes'=>'salary calculator SSS PhilHealth Pag-IBIG BIR deductions net pay'][$path] }}">@include('partials.icon',['name'=>$icon])<span><strong>{{ $label }}</strong><small>Explore the numbers and their sources</small></span><span>↗</span></a>@endforeach<a href="/sources" data-search-result data-keywords="sources trust freshness data research refresh">@include('partials.icon',['name'=>'shield'])<span><strong>Sources & freshness</strong><small>Follow the evidence behind every number</small></span><span>↗</span></a>
<a href="/about" data-search-result data-keywords="about developer author Jancee Kenn Abonita">@include('partials.icon',['name'=>'person'])<span><strong>About PesoLens</strong><small>Meet the developer and learn about the project</small></span><span>↗</span></a></div><p class="command-empty" hidden>No matches. Try “salary”, “bank fees”, “dollar” or “OFW”.</p><div class="command-footer"><span>↑ ↓ to move</span><span>Enter to open</span><span>Esc to close</span></div></dialog>
<script type="application/json" id="money-data">{!! json_encode(['fx'=>request()->is('exchange') ? $fx->map(fn($record)=>\Illuminate\Support\Arr::only($record,['key','value'])) : []],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
<script src="{{ asset('assets/portal.js') }}?v=6" defer></script><script src="{{ asset('assets/experience.js') }}?v=1" defer></script></body></html>
