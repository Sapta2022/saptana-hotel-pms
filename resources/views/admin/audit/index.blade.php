@extends('layouts.admin')
@section('title', 'Night audit')
@section('content')
@php $inr = fn ($v) => \App\Support\Money::inr($v); @endphp
<div class="topbar"><h1>Night audit <span class="muted">for {{ $date->format('D d M Y') }}</span></h1></div>
<p class="muted">The audit closes the business day: it freezes the day's charges, saves the day's numbers and moves the hotel to the next date. Run it after the last check-in and charge of the day.</p>
<div class="stats">
    <div class="stat"><b>{{ $preview['rooms_occupied'] }}/{{ $preview['rooms_available'] }}</b><span>Rooms occupied ({{ $preview['occupancy'] }}%)</span></div>
    <div class="stat"><b>{{ $inr($preview['total_revenue']) }}</b><span>Revenue incl. GST</span></div>
    <div class="stat"><b>{{ $inr($preview['received']) }}</b><span>Received today</span></div>
    <div class="stat"><b>{{ $inr($preview['adr']) }}</b><span>ADR</span></div>
</div>
<div class="grid g2" style="align-items:start">
<div class="card">
    <h3>Check before you run</h3>
    <p>@if($notArrived->count())<b style="color:#c0392b">{{ $notArrived->count() }}</b> arrival(s) not checked in:@else <span style="color:#1b8a5a">All arrivals are checked in.</span>@endif</p>
    @foreach($notArrived as $r)<div class="small"><a href="{{ route('admin.reservations.show', $r) }}">{{ $r->reference }}</a> {{ $r->guest?->name }} ({{ $r->status }})</div>@endforeach
    <p>@if($overstays->count())<b style="color:#c0392b">{{ $overstays->count() }}</b> guest(s) due to leave today or earlier and still in house:@else <span style="color:#1b8a5a">No overstays.</span>@endif</p>
    @foreach($overstays as $r)<div class="small"><a href="{{ route('admin.checkout.form', $r) }}">{{ $r->reference }}</a> {{ $r->guest?->name }} room {{ $r->room?->number }}</div>@endforeach
    <p>@if($inHouseOwing->count())<b>{{ $inHouseOwing->count() }}</b> in-house guest(s) with a balance (normal before check-out).@else No in-house balances.@endif</p>
    <p>@if($openShifts->count())<b style="color:#c0392b">{{ $openShifts->count() }}</b> cash shift(s) still open: {{ $openShifts->pluck('user.name')->join(', ') }}@else <span style="color:#1b8a5a">All cash shifts closed.</span>@endif</p>
    <p class="small muted">{{ $dirty }} room(s) still marked dirty.</p>
</div>
<div class="card">
    <h3>Run night audit</h3>
    @if($canRun)
    <form method="post" action="{{ route('admin.audit.run') }}" data-confirm="Close {{ $date->format('d M Y') }}? Charges for this day will be locked.">@csrf
        <label style="font-weight:400"><input type="checkbox" name="mark_no_shows" value="1"> Mark arrivals who did not show up as no-show</label>
        <p><button class="btn alt" type="submit">Run audit for {{ $date->format('d M') }}</button></p>
    </form>
    @else
        <p class="muted">This business day has not started yet, so there is nothing to audit.</p>
    @endif
</div>
</div>
<h3 style="margin-top:18px">Past audits</h3>
<div class="tablewrap"><table>
<thead><tr><th>Date</th><th class="num">Occupied</th><th class="num">Revenue</th><th></th></tr></thead>
<tbody>
@forelse($history as $a)<tr><td>{{ $a->business_date->format('d M Y') }}</td><td class="num">{{ $a->summary['rooms_occupied'] ?? '-' }}</td><td class="num">{{ number_format($a->summary['total_revenue'] ?? 0, 2) }}</td><td><a href="{{ route('admin.audit.show', $a) }}">Open</a></td></tr>
@empty<tr><td colspan="4" class="muted center">No audits run yet.</td></tr>@endforelse
</tbody></table></div>
@endsection
