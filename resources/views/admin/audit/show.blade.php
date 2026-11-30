@extends('layouts.admin')
@section('title', 'Night audit '.$audit->business_date->format('d M Y'))
@section('content')
@php $inr = fn ($v) => \App\Support\Money::inr($v); @endphp
<div class="topbar"><h1>Night audit: {{ $audit->business_date->format('D d M Y') }}</h1><div>
    <a class="btn ghost" href="{{ route('admin.audit.index') }}">Back</a><a class="btn ghost" href="#" onclick="window.print();return false">Print</a></div></div>
<div class="stats">
    <div class="stat"><b>{{ $s['rooms_occupied'] }}/{{ $s['rooms_available'] }}</b><span>Rooms ({{ $s['occupancy'] }}%)</span></div>
    <div class="stat"><b>{{ $inr($s['total_revenue']) }}</b><span>Revenue incl. GST</span></div>
    <div class="stat"><b>{{ $inr($s['adr']) }}</b><span>ADR</span></div>
    <div class="stat"><b>{{ $inr($s['revpar']) }}</b><span>RevPAR</span></div>
</div>
<div class="grid g2" style="align-items:start">
<div class="card"><h3>Revenue</h3><table>
    <tr><td>Rooms</td><td class="num">{{ number_format($s['room_revenue'],2) }}</td></tr>
    <tr><td>Add-ons</td><td class="num">{{ number_format($s['addon_revenue'],2) }}</td></tr>
    @foreach($s['extras'] ?? [] as $cat => $x)<tr><td>{{ config('hotel.folio_categories.'.$cat, $cat) }}</td><td class="num">{{ number_format($x['amount'],2) }}</td></tr>@endforeach
    <tr><td>GST</td><td class="num">{{ number_format($s['tax'],2) }}</td></tr>
    <tr><th>Total</th><th class="num">{{ number_format($s['total_revenue'],2) }}</th></tr></table></div>
<div class="card"><h3>Money received</h3><table>
    @forelse($s['payments'] as $m => $v)<tr><td>{{ $m }}</td><td class="num">{{ number_format($v,2) }}</td></tr>@empty<tr><td class="muted">None</td></tr>@endforelse
    <tr><th>Total</th><th class="num">{{ number_format($s['received'],2) }}</th></tr></table>
    <p class="small muted">Arrivals {{ $s['arrivals'] }} &middot; Departures {{ $s['departures'] }} &middot; Cancellations {{ $s['cancellations'] }} &middot; In house {{ $s['in_house'] }} (owing {{ $inr($s['in_house_balance']) }})</p></div>
</div>
@if(auth()->user()->isOwner() && $audit->id === \App\Models\NightAudit::query()->max('id'))
<form method="post" action="{{ route('admin.audit.reopen', $audit) }}" class="card" style="margin-top:14px" data-confirm="Reopen this day?">@csrf
    <h3>Reopen this day (owner)</h3>
    <div class="field"><label>Reason</label><input name="reason" required></div><button class="btn sm danger" type="submit">Reopen</button></form>
@endif
@endsection
