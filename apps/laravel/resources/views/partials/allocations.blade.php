@php($peak = $rows->max('value'))
@if($peak && ($enacted['value']??0)>0)
<div class="allocation-list">
    @foreach($rows as $row)
        <div style="--size:{{ round(100*$row['value']/$peak,2) }}%">
            <div><span>{{ $row['title'] }}</span><strong>₱{{ $row['value']>=1e12? number_format($row['value']/1e12,3).'T':number_format($row['value']/1e9,1).'B' }}</strong><small>{{ number_format($row['value']*100/$enacted['value'],1) }}%</small></div>
            <div class="allocation-track"><i></i></div>
        </div>
    @endforeach
</div>
<small class="allocation-note">Shares of the national total · Bars scaled to the largest sector</small>
@else<p>Waiting for verified sector figures.</p>@endif
