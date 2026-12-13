@php
$observations=$chartRows->values(); $first=$observations->first();$last=$observations->last();
@endphp
@if($observations->count()>1)
@php
$min=floor((float)$observations->min('value')/10)*10;$max=ceil((float)$observations->max('value')/10)*10;
$range=max(10,$max-$min);$start=strtotime($first->period);$end=strtotime($last->period);
$coordinates=$observations->map(fn($row)=>['x'=>round(48+(strtotime($row->period)-$start)/max(1,$end-$start)*612,2),'y'=>round(190-((float)$row->value-$min)/$range*155,2),'period'=>$row->period,'value'=>$row->value]);
$points=$coordinates->map(fn($p)=>$p['x'].','.$p['y'])->implode(' ');
@endphp
<svg viewBox="0 0 700 225" class="chart" role="img" aria-label="{{ $chartLabel }}, {{ $first->period }} to {{ $last->period }}, index {{ $min }} to {{ $max }}">
<defs><linearGradient id="shade-{{ $chartId }}" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#5478d4" stop-opacity=".14"/><stop offset="100%" stop-color="#5478d4" stop-opacity="0"/></linearGradient></defs>
@foreach(range(0,4) as $tick)<line class="gridline" x1="48" x2="660" y1="{{ 190-$tick/4*155 }}" y2="{{ 190-$tick/4*155 }}"/><text x="5" y="{{ 194-$tick/4*155 }}">{{ number_format($min+$tick/4*$range,0) }}</text>@endforeach
<polygon points="48,190 {{ $points }} 660,190" fill="url(#shade-{{ $chartId }})"/><polyline class="draw-line" pathLength="1" points="{{ $points }}" fill="none" stroke="{{ $chartId==='food'?'#799f4d':'#438974' }}" stroke-width="2.8" stroke-linejoin="round"/>
@foreach($coordinates as $point)<circle class="chart-point" data-tip="{{ substr($point['period'],0,7) }} · {{ number_format($point['value'],1) }}" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="5" fill="transparent"><title>{{ substr($point['period'],0,7) }}: {{ $point['value'] }}</title></circle>@endforeach
@foreach(range(0,4) as $tick)<text x="{{ 48+$tick/4*612 }}" y="215" text-anchor="{{ $tick===0?'start':($tick===4?'end':'middle') }}">{{ date('M Y',(int)($start+($end-$start)*$tick/4)) }}</text>@endforeach
</svg>
@else<p class="empty">No compatible observations for this selection.</p>@endif
