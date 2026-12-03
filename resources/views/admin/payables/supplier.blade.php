@extends('layouts.admin')
@section('title', $s->name)
@section('content')
<div class="topbar"><h1>{{ $s->name }}</h1><div><a class="btn ghost" href="{{ route('admin.payables.statement', $s) }}" target="_blank">Statement PDF</a><a class="btn ghost" href="{{ route('admin.payables.index') }}">Back</a></div></div>
<div class="grid g3" style="margin-bottom:12px">
    <div class="card"><div class="muted small">We owe</div><h2 style="margin:4px 0">&#8377;{{ number_format(max($balance, 0), 2) }}</h2></div>
    <div class="card"><div class="muted small">Paid on account (no bill yet)</div><h2 style="margin:4px 0">&#8377;{{ number_format($advance, 2) }}</h2></div>
    <div class="card"><div class="muted small">Credit period</div><h2 style="margin:4px 0">{{ $s->credit_days ?? config('hotel.default_credit_days') }} days</h2></div>
</div>
<div class="grid g2" style="align-items:start">
<div class="card"><h3>Record a bill</h3>
    <form method="post" action="{{ route('admin.payables.bill', $s) }}">@csrf
    <div class="grid g2"><div class="field"><label>Bill no. *</label><input name="bill_no" value="{{ old('bill_no') }}" required></div><div class="field"><label>Amount *</label><input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required></div></div>
    <div class="grid g2"><div class="field"><label>Bill date</label><input type="date" name="bill_date" value="{{ old('bill_date', today()->toDateString()) }}" required></div><div class="field"><label>Due date (blank = credit days)</label><input type="date" name="due_date" value="{{ old('due_date') }}"></div></div>
    <div class="field"><label>Against purchase order</label><select name="purchase_order_id"><option value="">-</option>@foreach ($unbilled as $po)<option value="{{ $po->id }}">{{ $po->number }} - &#8377;{{ number_format($po->total, 2) }}</option>@endforeach</select></div>
    <div class="field"><label>Notes</label><input name="notes"></div><button class="btn" type="submit">Save bill</button></form></div>
<div class="card"><h3>Make a payment</h3>
    <form method="post" action="{{ route('admin.payables.pay', $s) }}">@csrf
    <div class="grid g2"><div class="field"><label>Amount *</label><input type="number" step="0.01" min="0.01" name="amount" value="{{ $balance > 0 ? $balance : '' }}" required></div>
    <div class="field"><label>Method</label><select name="method">@foreach (config('hotel.payment_methods') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div></div>
    <div class="grid g2"><div class="field"><label>Paid on</label><input type="date" name="paid_on" value="{{ today()->toDateString() }}" required></div><div class="field"><label>Reference / UTR</label><input name="reference"></div></div>
    <div class="field"><label>Pay against</label><select name="supplier_bill_id"><option value="">Oldest bills first (any extra stays on account)</option>@foreach ($open as $b)<option value="{{ $b->id }}">{{ $b->bill_no }} - due {{ $b->due_date->format('d M') }} - &#8377;{{ number_format($b->outstanding(), 2) }}</option>@endforeach</select></div>
    <div class="field"><label>Note</label><input name="note"></div><button class="btn alt" type="submit">Record payment</button>
    <p class="muted small">The payment is also added to Expenses under Supplier payments.</p></form></div>
</div>
<h3 style="margin-top:16px">Open bills</h3>
<div class="tablewrap"><table><thead><tr><th>Bill</th><th>Date</th><th>Due</th><th class="num">Amount</th><th class="num">Outstanding</th><th></th></tr></thead><tbody>
@forelse ($open as $b)<tr><td>{{ $b->bill_no }}</td><td>{{ $b->bill_date->format('d M Y') }}</td><td>{{ $b->due_date->format('d M Y') }} @if($b->isOverdue())<span class="badge b-cancelled">overdue</span>@endif</td><td class="num">{{ number_format($b->amount, 2) }}</td><td class="num">{{ number_format($b->outstanding(), 2) }}</td>
<td>@if ($b->paid() <= 0)<form method="post" action="{{ route('admin.payables.bill.cancel', $b) }}" onsubmit="return confirm('Cancel this bill?')">@csrf<button class="btn sm danger" type="submit">Cancel</button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="muted">No open bills.</td></tr>@endforelse</tbody></table></div>
<h3 style="margin-top:16px">Ledger</h3>
<div class="tablewrap"><table><thead><tr><th>Date</th><th>Particulars</th><th class="num">Paid</th><th class="num">Billed</th><th class="num">Balance</th></tr></thead><tbody>
@foreach ($ledger as $r)<tr><td>{{ $r['date'] ? \Carbon\Carbon::parse($r['date'])->format('d M Y') : '' }}</td><td>{{ $r['text'] }}</td><td class="num">{{ $r['debit'] ? number_format($r['debit'], 2) : '' }}</td><td class="num">{{ $r['credit'] ? number_format($r['credit'], 2) : '' }}</td><td class="num">{{ number_format($r['balance'], 2) }}</td></tr>@endforeach</tbody></table></div>
@endsection
