<!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#203c33">
<meta name="description" content="See Philippine wages, the economy, public budgets, exchange rates, bank fees and fuel changes through one clearer lens.">
<title>{{ $pageTitle ?? "PesoLens · Your sahod. A clearer picture." }}</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('assets/sahodcheck-mark.svg') }}">
<link rel="stylesheet" href="{{ asset('assets/dashboard.css') }}?v=4"><link rel="stylesheet" href="{{ asset('assets/money.css') }}?v=1">
<script src="{{ asset('assets/dashboard.js') }}?v=4" defer></script><script src="{{ asset('assets/money.js') }}?v=1" defer></script>
<link rel="stylesheet" href="{{ asset('assets/portal.css') }}?v=3"></head><body class="money-page {{ $bodyClass ?? '' }}">
<a class="skip-link" href="#main-content">Skip to content</a><header class="site-header"><div class="nav-shell">
<a class="brand" href="/" aria-label="PesoLens home"><img src="{{ asset('assets/sahodcheck-mark.svg') }}" width="40" height="40" alt=""><span>Peso<span class="brand-light">Lens</span><span class="brand-period">.</span></span></a>
@php $navigation=['wages'=>'Wages','economy'=>'Economy','exchange'=>'Exchange','budgets'=>'Budgets','banks'=>'Banks','fuel'=>'Fuel','news'=>'News','taxes'=>'Taxes']; @endphp
<nav aria-label="Main navigation">@foreach($navigation as $path=>$label)<a href="/{{ $path }}" @if(request()->is($path)) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
<div class="nav-actions"><button class="motion-toggle" type="button" aria-pressed="false" aria-label="Pause decorative motion"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="pause-icon" d="M9 5v14M15 5v14"/><path class="play-icon" d="m8 5 11 7-11 7Z"/></svg></button><a class="location-pill" href="/location" data-location-pill>⌖ Locating region…</a><button type="button" class="menu-toggle" aria-expanded="false" aria-controls="mobile-nav" aria-label="Open navigation"><span></span><span></span></button></div>
</div><nav id="mobile-nav" class="mobile-nav" aria-label="Mobile navigation" hidden><a href="/">Home</a>@foreach($navigation as $path=>$label)<a href="/{{ $path }}" @if(request()->is($path)) aria-current="page" @endif>{{ $label }}</a>@endforeach<a href="/sources">Sources & refreshes</a></nav></header>
<main id="main-content">@yield('content')</main><footer class="money-footer"><a class="brand" href="/">Peso<span class="brand-light">Lens.</span></a><p>Make sense of your money.<br>Built with public sources and open methods.<br><small>Official NWPC & PSA data. Independent project; no agency endorsement.</small></p><div><a href="/wages">Wages & living</a><a href="/sources">Sources & freshness</a><a href="/exports/money.csv">Download money data CSV ↗</a><a href="/exports/regional-data.csv">Download regional wage CSV ↗</a></div></footer>
<script type="application/json" id="money-data">{!! json_encode(['fx'=>$fx ?? []],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
<script src="{{ asset('assets/portal.js') }}?v=4" defer></script></body></html>
