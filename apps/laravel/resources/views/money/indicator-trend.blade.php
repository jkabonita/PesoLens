@php
$trendRows = $economy_history->where('key',$item['key'])->filter(fn($r)=>is_numeric($r['value']) && preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/',$r['period']))->sortBy('period')->take(-24)->values();
$trendMin = $trendRows->min('value'); $trendMax = $trendRows->max('value');
$trendPoints = $trendRows->map(fn($r,$i)=>number_format(8+$i/max(1,$trendRows->count()-1)*284,2,'.','').','.number_format(64-($r['value']-$trendMin)/max(0.001,$trendMax-$trendMin)*50,2,'.',''))->join(' ');
@endphp
@if($trendRows->count()>1)
<div class="indicator-trend"><svg viewBox="0 0 300 80" role="img" aria-label="{{ $item['title'] }}: last {{ $trendRows->count() }} observations from {{ $trendRows->first()['period'] }} to {{ $trendRows->last()['period'] }}"><path d="M8 70H292" stroke="#dce4d4" fill="none"/><polyline points="{{ $trendPoints }}" fill="none" stroke="#5d8154" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg><div><span>{{ $trendRows->first()['period'] }}</span><span>{{ $trendRows->last()['period'] }}</span></div><small>Last {{ $trendRows->count() }} observations · each chart uses its own value range</small></div>
@endif
