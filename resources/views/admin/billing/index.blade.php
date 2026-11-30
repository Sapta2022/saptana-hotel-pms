@extends('layouts.admin')
@section('title', 'Billing')
@section('content')
<div class="topbar"><h1>Invoices</h1><div>
    <a class="btn ghost" href="{{ route('admin.payments.index') }}">Payments</a>
    <a class="btn ghost" href="{{ route('admin.export.invoices', request()->only('from','to')) }}">Export CSV</a></div></div>
<form class="toolbar" method="get">
    <div class="field"><label>Search</label><input name="q" value="{{ request('q') }}" placeholder="Number, name, GSTIN"></div>
    <div class="field"><label>From</label><input type="date" name="from" value="{{ request('from') }}"></div>
    <div class="field"><label>To</label><input type="date" name="to" value="{{ request('to') }}"></div>
    <button class="btn ghost" type="submit">Filter</button>
</form>
<div class="stats">
    <div class="stat"><b>{{ \App\Support\Money::inr($totalTaxable) }}</b><span>Taxable value</span></div>
    <div class="stat"><b>{{ \App\Support\Money::inr($totalTax) }}</b><span>GST collected</span></div>
    <div class="stat"><b>{{ \App\Support\Money::inr($totalGrand) }}</b><span>Invoiced total</span></div>
</div>
<div class="tablewrap"><table>
<thead><tr><th>Number</th><th>Date</th><th>Bill to</th><th>Booking</th><th class="num">GST</th><th class="num">Total</th><th>Status</th></tr></thead>
<tbody>
@forelse ($rows as $i)
<tr><td><a href="{{ route('admin.invoices.show', $i) }}"><b>{{ $i->number }}</b></a></td><td>{{ $i->issued_on->format('d M Y') }}</td>
<td>{{ $i->bill_to_name }}<div class="muted small">{{ $i->bill_to_gstin }}</div></td>
<td>@if($i->reservation)<a href="{{ route('admin.reservations.show', $i->reservation) }}">{{ $i->reservation->reference }}</a>@endif</td>
<td class="num">{{ number_format($i->tax_total, 2) }}</td><td class="num">{{ number_format($i->grand_total, 2) }}</td>
<td><span class="badge b-{{ $i->status }}">{{ $i->status }}</span></td></tr>
@empty<tr><td colspan="7" class="muted center">No invoices yet.</td></tr>@endforelse
</tbody></table></div>
{{ $rows->links() }}
@endsection
