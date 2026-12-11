@php
$logo = collect(config('institutions.logos', []))->first(fn($entry)=>str_contains(mb_strtolower($institutionName),mb_strtolower($entry['match'])));
@endphp
@if($logo)<img class="institution-logo" src="{{ $logo['url'] }}" alt="{{ $logo['name'] }} logo" loading="lazy" referrerpolicy="no-referrer" data-source-logo>@else<span class="institution-logo logo-initial" aria-label="{{ $institutionName }}">{{ mb_substr($institutionName,0,2) }}</span>@endif
