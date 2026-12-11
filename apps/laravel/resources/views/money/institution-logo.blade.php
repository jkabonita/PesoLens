@php
$logo = \App\Services\InstitutionBranding::find($institutionName);
$initials = \App\Services\InstitutionBranding::initials($institutionName);
@endphp
@if($logo)<img class="institution-logo {{ ($logo['dark_background']??false)?'logo-on-dark':'' }}" src="{{ $logo['url'] }}" alt="{{ $logo['name'] }} {{ $logo['asset_type'] ?? 'logo' }}" title="Identity image from {{ $logo['source_url'] }}" width="96" height="48" loading="lazy" referrerpolicy="no-referrer" data-source-logo data-logo-initials="{{ $initials }}">@else<span class="institution-logo logo-initial" aria-label="{{ $institutionName }} — official logo unavailable" title="Official logo unavailable; initials shown">{{ $initials }}</span>@endif
