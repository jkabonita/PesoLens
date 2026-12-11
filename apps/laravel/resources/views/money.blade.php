@extends('layouts.portal')
@section('content')
<section class="money-hero" aria-labelledby="money-title"><div>
<span class="eyebrow"><span class="live-dot"></span> THE PHILIPPINES, THROUGH YOUR WALLET</span>
<h1 id="money-title">Your sahod.<br><span>A clearer picture.</span></h1>
<p>A day’s work means different things across the Philippines. Follow your wages, everyday costs and the money decisions that shape them.</p>
<div class="hero-actions"><a class="button primary large" href="/economy">Explore the numbers ↗</a><a class="text-link" href="/wages#calculator">Check my sahod →</a></div>
<div class="hero-facts"><span><strong>18</strong> regions in focus</span><span class="fact-divider"></span><span>Sources you can open. Context you can use.</span></div>
</div><div class="lens-board" aria-label="A snapshot of the Philippine money dashboard">
<div class="lens-orbit" aria-hidden="true"></div><div class="board-label">YOUR MONEY, IN FOCUS <span>↗</span></div>
<div class="board-main"><span>One US dollar, in pesos</span><strong>{{ $usd?'₱'.number_format($usd['value'],4):'Awaiting BSP' }}</strong><small>BSP reference · {{ $fx_date??'No bulletin loaded' }}</small></div>
<div class="board-line" aria-hidden="true"><svg viewBox="0 0 450 100"><path d="M0 70Q35 85 70 56T140 62T220 35T300 45T380 15T450 22"/></svg></div>
<small class="board-art-note">Decorative line · not historical rate data</small><div class="board-bottom"><span><i class="live-dot"></i> Daily FX · Weekly source checks</span><span>₱</span></div>
<a class="floating-insight" href="/banks"><span class="insight-icon">↗</span><div><small>LESS FRICTION. MORE SAVINGS.</small><strong>See where transfers are free</strong></div></a>
</div></section>
<div class="trust-ribbon"><span>TRACE IT TO<br><b>THE SOURCE</b></span><a href="https://www.bsp.gov.ph/" target="_blank" rel="noopener">@include('money.institution-logo',['institutionName'=>'BSP'])<span>Exchange rates<br>& economy</span></a><a href="https://www.dbm.gov.ph/" target="_blank" rel="noopener">@include('money.institution-logo',['institutionName'=>'DBM'])<span>Public budgets<br>& documents</span></a><a href="https://doe.gov.ph/" target="_blank" rel="noopener">@include('money.institution-logo',['institutionName'=>'DOE'])<span>Fuel reports<br>& energy news</span></a><a href="https://nwpc.dole.gov.ph/" target="_blank" rel="noopener"><img src="{{ asset('assets/nwpc-logo.png') }}" width="60" height="48" alt="NWPC logo"><span>Regional<br>minimum wages</span></a><a href="https://openstat.psa.gov.ph/" target="_blank" rel="noopener"><img src="{{ asset('assets/psa-logo.svg') }}" width="48" height="48" alt="PSA source badge"><span>CPI, food<br>& poverty</span></a></div>

@include('money.home')
@endsection
