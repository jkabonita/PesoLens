@php
    $section = request()->segment(1) ?: 'news';
    $context = app(\App\Services\SectionContext::class);
    $contextSources = $context->forSection($section, $section_context ?? null);
    $sectionNews = $context->headlinesForSection($section, $news ?? null);
@endphp
@if($contextSources->isNotEmpty())
<section class="money-section" aria-labelledby="section-context-heading">
    <div class="money-heading"><div><span class="eyebrow">FOLLOW THE ORIGINAL SOURCES</span><h2 id="section-context-heading">Source information and updates</h2><p>Official guidance and publisher context relevant to this section. Check times describe retrieval; original documents determine effective dates.</p></div></div>
    <div class="news-grid">
    @foreach($contextSources as $source)
        <article class="news-card">
            <span class="eyebrow">{{ ($source['retrieval_method'] ?? null) === 'llamaparse-fast' ? 'Recovered source links' : 'Source links' }}</span>
            <h3><a href="{{ $source['source_url'] }}" target="_blank" rel="noopener">{{ $source['title'] }}</a></h3>
            @if(!empty($source['description']))<p>{{ $source['description'] }}</p>@endif
            <ul>@foreach($source['links'] as $link)<li><a href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['title'] }}</a></li>@endforeach</ul>
            <p class="small-print">Checked {{ \Carbon\Carbon::parse($source['checked_at'])->timezone('Asia/Manila')->format('M j, Y - g:i A') }} PHT. {{ $source['stale'] ? 'Last saved links. Check overdue or unavailable' : 'Recently checked' }}. Source claims retain their original dates and conditions.</p>
        </article>
    @endforeach
    </div>
</section>
@endif
@if($sectionNews->isNotEmpty())
<section class="money-section" aria-labelledby="section-news-heading">
    <div class="money-heading"><div><span class="eyebrow">PHILIPPINE REPORTING</span><h2 id="section-news-heading">Related headlines</h2><p>Saved publisher reporting relevant to this section. Original publication dates and source conditions apply.</p></div></div>
    <div class="news-grid">
        @foreach($sectionNews as $story)
            @include('money.news-card')
        @endforeach
    </div>
</section>
@endif
