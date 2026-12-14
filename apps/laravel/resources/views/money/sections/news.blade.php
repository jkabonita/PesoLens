<section class="money-section">
    <span class="eyebrow">PHILIPPINE MONEY DESK</span>
    <h1 class="page-title">The headlines.<br><em>The original reporting.</em></h1>
    <p class="page-lead">Follow Philippine news on savings, loans, investments, trading, crypto and the economy. We check publishers every three hours at 15 minutes past the hour, Philippine time. Choose a headline to read the original story.</p>
    @if($news_checked_at)
        <p class="small-print">Latest successful publisher check: <time datetime="{{ $news_checked_at }}">{{ \Carbon\Carbon::parse($news_checked_at)->timezone('Asia/Manila')->format('M j, Y · g:i A') }} PHT</time>. Google News adds discovery links from approved publishers; index metadata is labeled.</p>
    @endif
    <div class="filter-bar">
        <label>Search headlines<input type="search" data-news-search placeholder="Try PSEi, SSS, bitcoin…"></label>
        <label>Topic<select data-news-topic>
            <option value="">All topics</option>
            <option value="economy">Economy & money</option>
            <option value="banking">Banking & savings</option>
            <option value="loans">Loans & credit</option>
            <option value="investments">Investing & trading</option>
            <option value="crypto">Crypto & digital assets</option>
            <option value="energy">Energy</option>
            <option value="taxes">Taxes</option>
            <option value="budget">Public budgets</option>
        </select></label>
        <label>Publisher<select data-news-publisher><option value="">All publishers</option>@foreach($publishers as $publisher)<option>{{ $publisher['name'] }}</option>@endforeach</select></label>
        <span data-news-count class="count-chip" role="status">{{ $news->count() }} headlines</span>
    </div>
    <details class="publisher-directory">
        <summary>{{ $publishers->count() }} publisher connections · view check status</summary>
        <p class="small-print">General news and regional outlets are filtered for money-related headlines. Feeds and listings use a 150-minute cache; LlamaParse recovery uses a one-day cache. Check time and publication time are different. Scheduled starts may be delayed.</p>
        <div class="publisher-grid">
            @foreach($publishers as $publisher)
                @php
                    $health=$sources->firstWhere('name',$publisher['name'].' feed') ?? $sources->firstWhere('name',$publisher['name'].' headlines');
                    $healthy=$health?->status==='ok';
                @endphp
                <article class="publisher-card">
                    @include('money.institution-logo',['institutionName'=>$publisher['name']])
                    <h3>{{ $publisher['name'] }}</h3>
                    <span class="publisher-status {{ $healthy?'':'issue' }}">{{ $healthy?'Connection checked':($health?'Unavailable / review':'Awaiting first check') }}</span>
                    @if($health)<time datetime="{{ $health->checked_at }}">Checked {{ \Carbon\Carbon::parse($health->checked_at)->timezone('Asia/Manila')->format('M j, Y · g:i A') }} PHT</time>@endif
                    <small>{{ $publisher['focus'] ?? ($publisher['business']?'Business-focused source':'Money headlines from general or regional coverage') }}</small>
                    <a href="{{ $publisher['home'] }}" target="_blank" rel="noopener">Visit publisher ↗</a>
                    @foreach($publisher['sections'] ?? [] as $section)
                        @php($sectionHealth = $sources->firstWhere('name', $publisher['name'].' '.$section['name'].' headlines'))
                        <small><a href="{{ $section['url'] }}" target="_blank" rel="noopener">{{ $section['name'] }} ↗</a> · {{ $sectionHealth?->status === 'ok' ? 'Checked' : ($sectionHealth ? 'Unavailable / review' : 'Awaiting first check') }}</small>
                    @endforeach
                </article>
            @endforeach
        </div>
    </details>
    <div class="news-grid">
        @forelse($news as $story)
            <div data-news-item data-topic="{{ $story['category'] }}" data-publisher="{{ $story['publisher'] ?? preg_replace('/ (headlines|feed)$/','',$story['source_name']) }}">@include('money.news-card')</div>
        @empty<p>No verified headlines loaded. See <a href="/sources">source status</a>.</p>@endforelse
    </div>
    <p data-news-empty hidden>No headlines match these filters. Try another topic or publisher.</p>
    <div class="pagination" data-pagination="news" hidden><button type="button" data-page-prev aria-label="Previous headline page">← Previous</button><span data-page-status role="status"></span><button type="button" data-page-next aria-label="Next headline page">Next →</button></div>
    <p class="small-print">Headlines, short publisher-provided feed descriptions, bylines, publication dates and original links are displayed. Opinion, fact-checks and forecasts retain the publisher's wording. Fuel forecasts never become confirmed price adjustments. Publication dates are marked unavailable when not supplied by the publisher.</p>
</section>
