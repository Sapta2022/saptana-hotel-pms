@extends('layouts.admin')
@section('title', $e->number)
@section('content')
<div class="topbar"><h1>{{ $e->number }} <span class="badge b-{{ $e->status }}">{{ $e->status }}</span></h1><div>
    <a class="btn ghost" href="{{ route('admin.banquet.pdf', $e) }}" target="_blank">{{ $e->invoice_no ? 'Invoice PDF' : 'Quotation PDF' }}</a>
    <a class="btn ghost" href="{{ route('admin.banquet.edit', $e) }}">Edit</a><a class="btn ghost" href="{{ route('admin.banquet.index') }}">Back</a></div></div>
<div class="grid g2" style="align-items:start">
<div class="card">
    <p><b>{{ $e->client_name }}</b> {{ $e->client_phone }} {{ $e->client_email }}@if($e->client_gstin)<br>GSTIN {{ $e->client_gstin }}@endif<br>
    <span class="muted">{{ config('hotel.banquet_types')[$e->type] ?? $e->type }} &middot; {{ $e->hall?->name ?? 'hall not decided' }} &middot; {{ $e->event_date->format('D d M Y') }}, {{ $e->start_time }}-{{ $e->end_time }} &middot; {{ $e->guests }} guests</span></p>
    @if ($e->notes)<p>{{ $e->notes }}</p>@endif
    <div class="tablewrap"><table><thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">GST %</th><th class="num">Amount</th></tr></thead><tbody>
    @foreach ($lines as $l)<tr><td>{{ $l['desc'] }}</td><td class="num">{{ rtrim(rtrim(number_format($l['qty'], 2, '.', ''), '0'), '.') }}</td><td class="num">{{ number_format($l['unit'], 2) }}</td><td class="num">{{ rtrim(rtrim(number_format($l['gst_rate'], 2, '.', ''), '0'), '.') }}</td><td class="num">{{ number_format($l['taxable'], 2) }}</td></tr>@endforeach
    <tr><td colspan="4" class="num">GST</td><td class="num">{{ number_format($e->tax_total, 2) }}</td></tr>
    <tr><th colspan="4" class="num">Total</th><th class="num">&#8377;{{ number_format($e->total, 2) }}</th></tr>
    <tr><td colspan="4" class="num">Received</td><td class="num">{{ number_format($e->paid(), 2) }}</td></tr>
    <tr><th colspan="4" class="num">Balance</th><th class="num">&#8377;{{ number_format($e->balance(), 2) }}</th></tr></tbody></table></div>
    @if ($e->invoice_no)<p><span class="badge b-paid">Tax invoice {{ $e->invoice_no }}</span> {{ $e->invoiced_on?->format('d M Y') }}</p>@endif
</div>
<div>
<div class="card"><h3>Status</h3>
    @php $next = ['enquiry' => ['tentative' => 'Hold the hall (tentative)', 'confirmed' => 'Confirm booking'], 'tentative' => ['confirmed' => 'Confirm booking'], 'confirmed' => ['completed' => 'Mark event completed'], 'completed' => [], 'cancelled' => []][$e->status]; @endphp
    @foreach ($next as $to => $label)<form method="post" action="{{ route('admin.banquet.status', [$e, $to]) }}" style="display:inline">@csrf<button class="btn sm" type="submit">{{ $label }}</button></form> @endforeach
    @if (! in_array($e->status, ['completed', 'cancelled']))<form method="post" action="{{ route('admin.banquet.status', [$e, 'cancelled']) }}" style="display:inline" onsubmit="return confirm('Cancel this booking? The hall is released.')">@csrf<button class="btn sm danger" type="submit">Cancel</button></form>@endif
    @if (! $e->invoice_no && in_array($e->status, ['confirmed', 'completed']))
        <form method="post" action="{{ route('admin.banquet.invoice', $e) }}" style="margin-top:10px" onsubmit="return confirm('Issue the GST tax invoice? Prices are frozen after this.')">@csrf<button class="btn alt" type="submit">Issue tax invoice</button></form>@endif
</div>
@if ($e->status !== 'cancelled')
<div class="card"><h3>Payments</h3>
    <form method="post" action="{{ route('admin.banquet.pay', $e) }}" class="toolbar">@csrf
        <div class="field"><label>Amount</label><input type="number" step="0.01" min="0.01" name="amount" value="{{ $e->balance() > 0 ? $e->balance() : '' }}" required></div>
        <div class="field"><label>Method</label><select name="method">@foreach (config('hotel.payment_methods') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div class="field"><label>Reference</label><input name="reference"></div>
        <div class="field"><label>&nbsp;</label><button class="btn" type="submit">{{ $e->status === 'completed' ? 'Receive payment' : 'Receive advance' }}</button></div></form>
    <div class="tablewrap"><table><thead><tr><th>Date</th><th>Type</th><th>Method</th><th class="num">Amount</th></tr></thead><tbody>
    @forelse ($e->payments as $p)<tr><td>{{ $p->created_at->format('d M H:i') }}</td><td>{{ $p->type }}</td><td>{{ $p->method }}</td><td class="num">{{ $p->type === 'refund' ? '-' : '' }}{{ number_format($p->amount, 2) }}</td></tr>@empty<tr><td colspan="4" class="muted">No payments yet.</td></tr>@endforelse</tbody></table></div>
    @if ($e->paid() > 0)<details style="margin-top:8px"><summary class="small">Refund money</summary>
    <form method="post" action="{{ route('admin.banquet.pay', $e) }}" class="toolbar">@csrf<input type="hidden" name="refund" value="1">
        <div class="field"><label>Amount</label><input type="number" step="0.01" min="0.01" name="amount" required></div>
        <div class="field"><label>Method</label><select name="method">@foreach (config('hotel.payment_methods') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div class="field"><label>Reason</label><input name="note"></div>
        <div class="field"><label>&nbsp;</label><button class="btn ghost" type="submit">Refund</button></div></form></details>@endif
</div>@endif
</div></div>
@endsection
