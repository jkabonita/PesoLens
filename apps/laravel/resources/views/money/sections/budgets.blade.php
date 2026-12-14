<section id="budgets" class="money-section"><div class="money-heading"><div><span class="eyebrow">PUBLIC FUNDS</span><h2>Philippine national budget</h2><p>Compare what Congress authorized with the next executive proposal. The figures show allocations. Actual spending is reported separately.</p></div></div>
<div class="budget-grid"><div class="budget-summary"><span class="card-kicker">{{ $enacted['fiscal_year']??'—' }} · ENACTED BUDGET</span><strong>{{ $enacted?'₱'.number_format($enacted['value']/1e12,3).'T':'Awaiting verified total' }}</strong><p>A national plan for public spending. The amount appropriated is different from the amount released or spent.</p>@if($enacted)<a href="{{ $enacted['source_url'] }}" target="_blank" rel="noopener">Read DBM's enacted budget briefer ↗</a>@endif
<div class="budget-next"><span>{{ $proposed['fiscal_year']??'Next year' }} · EXECUTIVE PROPOSAL</span><b>{{ $proposed?'₱'.number_format($proposed['value']/1e12,3).'T':'Not yet verified' }}</b>@if($proposed)<a href="{{ $proposed['source_url'] }}" target="_blank" rel="noopener">President's Budget Message ↗</a>@endif</div></div>
<div class="budget-sectors panel"><div class="mini-heading"><h3>Priority sectors, {{ $enacted['fiscal_year']??'—' }}</h3><small>DBM</small></div>
@include('partials.allocations',['rows'=>$sectors])
<p class="small-print">DBM lists selected priorities. The figures cover part of the national budget.</p></div></div>
<div class="budget-stages">
<div><span class="stage-dot">1</span><strong>Proposed NEP</strong><p>Executive proposal from DBM. Not yet an appropriation.</p></div>
<div><span class="stage-dot">2</span><strong>House-approved GAB</strong><p>Requires a dated House document. No unverified total is displayed.</p></div>
<div><span class="stage-dot">3</span><strong>Senate-approved</strong><p>Committee versions and third reading are distinct. Direct portal retrieval is currently blocked.</p><a href="https://budget-transparency-portal.senate.gov.ph/" target="_blank" rel="noopener">Senate portal ↗</a></div>
<div><span class="stage-dot">4</span><strong>Bicameral agreement</strong><p>Reconciled bill requires a separate confirmed source.</p></div>
<div><span class="stage-dot">5</span><strong>Signed GAA</strong><p>Enacted appropriation, separate from releases and actual spending.</p></div></div>
<details class="history-disclosure"><summary>Browse the official budget document library ({{ $documents->count() }})</summary><div class="document-grid">@foreach($documents as $doc)<a href="{{ $doc['source_url'] }}" target="_blank" rel="noopener">{{ $doc['title'] }} <span>↗</span></a>@endforeach</div></details>
</section>
