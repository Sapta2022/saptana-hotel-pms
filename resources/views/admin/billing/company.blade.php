@extends('layouts.admin')
@section('title', $c->name)
@section('content')
@php $inr = fn ($v) => \App\Support\Money::inr($v); @endphp
<div class="topbar"><h1>{{ $c->name }}</h1><a class="btn ghost" href="{{ route('admin.company-accounts.index') }}">Back</a></div>
<div class="stats">
    <div class="stat"><b>{{ $inr($c->credit_limit) }}</b><span>Credit limit</span></div>
    <div class="stat"><b style="color:{{ $owing > 0 ? '#c0392b' : '#1b8a5a' }}">{{ $inr($owing) }}</b><span>Owes</span></div>
    <div class="stat"><b>{{ $available === null ? 'No limit' : $inr($available) }}</b><span>Credit available</span></div>
</div>
<div class="grid g2" style="align-items:start">
<div class="card"><h3>Record a payment from the company</h3>
    <form method="post" action="{{ route('admin.company-accounts.settle', $c) }}">@csrf
        <div class="grid g3">
            <div class="field"><label>Amount</label><input type="number" step="0.01" min="0.01" name="amount" value="{{ $owing > 0 ? $owing : '' }}" required></div>
            <div class="field"><label>Method</label><select name="method">@foreach(['bank','upi','cheque','cash','other'] as $m)<option>{{ $m }}</option>@endforeach</select></div>
            <div class="field"><label>Reference</label><input name="reference" placeholder="UTR / cheque no."></div>
        </div><button class="btn" type="submit">Record payment</button></form></div>
<div class="card"><h3>Open invoices billed to this company</h3>
    @forelse($invoices as $i)<div class="small"><a href="{{ route('admin.invoices.show', $i) }}">{{ $i->number }}</a> {{ $i->issued_on->format('d M Y') }} <b>{{ number_format($i->grand_total,2) }}</b></div>@empty<div class="muted small">None.</div>@endforelse</div>
</div>
<h3 style="margin-top:18px">Statement</h3>
<div class="tablewrap"><table>
<thead><tr><th>Date</th><th>Booking</th><th>Entry</th><th class="num">Billed</th><th class="num">Paid</th></tr></thead>
<tbody>
@forelse($entries as $e)<tr><td>{{ optional($e->paid_at)->format('d M Y') }}</td><td>@if($e->reservation)<a href="{{ route('admin.reservations.show', $e->reservation) }}">{{ $e->reservation->reference }}</a> {{ $e->reservation->guest?->name }}@endif</td>
<td>{{ $e->type === 'credit' ? 'Stay billed to company' : 'Payment received ('.$e->method.')' }} {{ $e->reference }}</td>
<td class="num">{{ $e->type === 'credit' ? number_format($e->amount,2) : '' }}</td><td class="num">{{ $e->type === 'settlement' ? number_format($e->amount,2) : '' }}</td></tr>
@empty<tr><td colspan="5" class="muted center">No entries.</td></tr>@endforelse
</tbody></table></div>
@endsection
