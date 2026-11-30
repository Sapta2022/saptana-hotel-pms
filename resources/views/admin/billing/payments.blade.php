@extends('layouts.admin')
@section('title', 'Payments')
@section('content')
<div class="topbar"><h1>Payments</h1><div>
    <a class="btn ghost" href="{{ route('admin.billing.index') }}">Invoices</a>
    <a class="btn ghost" href="{{ route('admin.export.payments', request()->only('from','to')) }}">Export CSV</a></div></div>
<form class="toolbar" method="get">
    <div class="field"><label>Method</label><select name="method"><option value="">All</option>@foreach (['cash','upi','card','bank','cheque','razorpay','other'] as $m)<option value="{{ $m }}" @selected(request('method')===$m)>{{ $m }}</option>@endforeach</select></div>
    <div class="field"><label>From</label><input type="date" name="from" value="{{ request('from') }}"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="{{ request('to') }}"></div>
    <button class="btn ghost" type="submit">Filter</button>
</form>
<div class="stats"><div class="stat"><b>{{ \App\Support\Money::inr($total) }}</b><span>Net received (this filter)</span></div></div>
<div class="tablewrap"><table>
<thead><tr><th>When</th><th>Booking</th><th>Guest</th><th>Type</th><th>Method</th><th class="num">Amount</th></tr></thead>
<tbody>
@forelse ($rows as $p)
<tr><td>{{ optional($p->paid_at)->format('d M Y H:i') }}</td>
<td>@if($p->reservation)<a href="{{ route('admin.reservations.show', $p->reservation) }}">{{ $p->reservation->reference }}</a>@endif</td>
<td>{{ $p->reservation?->guest?->name }}</td>
<td>{{ $p->type }} @if($p->demo)<span class="badge">demo</span>@endif</td><td>{{ $p->method }}</td>
<td class="num">{{ $p->type === 'refund' ? '-' : '' }}{{ number_format($p->amount, 2) }}</td></tr>
@empty<tr><td colspan="6" class="muted center">No payments found.</td></tr>@endforelse
</tbody></table></div>
{{ $rows->links() }}
@endsection
