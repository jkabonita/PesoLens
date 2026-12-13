<a class="news-card" href="{{ $story['source_url'] }}" target="_blank" rel="noopener">
    <span class="news-source">@include('money.institution-logo',['institutionName'=>$story['publisher']??$story['source_name']]){{ $story['publisher'] ?? preg_replace('/ (headlines|feed)$/','',$story['source_name']) }} · {{ $story['category'] }}</span>
    <h3>{{ $story['title'] }}</h3>
    @if(!empty($story['description']))<p>{{ $story['description'] }}</p>@endif
    @if(!empty($story['author']))<small>By {{ $story['author'] }}</small>@endif
    @if($story['published_at'])
        @php
            $dateOnly=($story['publication_precision']??null)==='day' || preg_match('/^\d{4}-\d{2}-\d{2}$/',$story['published_at']);
            $published=\Carbon\Carbon::parse($story['published_at'],'Asia/Manila')->timezone('Asia/Manila');
        @endphp
        <small>Published {{ $published->format($dateOnly?'M j, Y':'M j, Y · g:i A') }}{{ $dateOnly?'':' PHT' }}</small>
    @else
        <small>Publication date unavailable</small>
    @endif
    @if(($story['retrieval_method']??null)==='crawl4ai-google-news')<small>Discovered via Google News · index publication time</small>@endif
    @if($story['stale']??false)<small>Last retained headline · publisher check overdue</small>@endif
    <small>Read at source ↗</small>
</a>
