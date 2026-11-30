@extends('layouts.admin')
@section('title', 'Cash shift')
@section('content')
@php $inr = fn ($v) => \App\Support\Money::inr($v); @endphp
<div class="topbar"><h1>Shift: {{ $s->user?->name }} <span class="muted">{{ $s->opened_at->format('d M H:i') }}{{ $s->closed_at ? ' to '.$s->closed_at->format('d M H:i') : ' (open)' }}</span></h1><a class="btn ghost" href="{{ route('admin.cash.index') }}">Back</a></div>
<div class="stats">
    <div class="stat"><b>{{ $inr($s->opening_cash) }}</b><span>Opening cash</span></div>
    <div class="stat"><b>{{ $inr($expected) }}</b><span>Expected in drawer</span></div>
    @if($s->closed_at)
    <div class="stat"><b>{{ $inr($s->counted_cash) }}</b><span>Counted</span></div>
    <div class="stat"><b style="color:{{ abs($s->difference) > 0.009 ? '#c0392b' : '#1b8a5a' }}">{{ $inr($s->difference) }}</b><span>Difference (+ over, - short)</span></div>
    @endif
</div>
@if($s->note)<p>Note: {{ $s->note }}</p>@endif
<div class="tablewrap"><table>
<thead><tr><th>Time</th><th>Booking</th><th>Type</th><th>Method</th><th class="num">Amount</th></tr></thead>
<tbody>
@forelse($payments as $p)
<tr><td>{{ optional($p->paid_at)->format('d M H:i') }}</td><td>@if($p->reservation)<a href="{{ route('admin.reservations.show', $p->reservation) }}">{{ $p->reservation->reference }}</a> {{ $p->reservation->guest?->name }}@endif</td>
<td>{{ $p->type }}</td><td>{{ $p->method }}</td><td class="num">{{ $p->type==='refund' ? '-' : '' }}{{ number_format($p->amount,2) }}</td></tr>
@empty<tr><td colspan="5" class="muted center">No payments in this shift.</td></tr>@endforelse
</tbody></table></div>
@endsection
