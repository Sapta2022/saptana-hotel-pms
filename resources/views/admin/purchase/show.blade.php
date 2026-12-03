@extends('layouts.admin')
@section('title', $o->number)
@section('content')
<div class="topbar"><h1>{{ $o->number }} <span class="badge">{{ $o->status }}</span></h1><div><a class="btn ghost" href="{{ route('admin.purchase.pdf', $o) }}" target="_blank">PDF</a> <a class="btn ghost" href="{{ route('admin.purchase.index') }}">All orders</a></div></div>
<div class="card"><p><b>{{ $o->supplier?->name }}</b> {{ $o->supplier?->phone }} {{ $o->supplier?->gstin ? '- GSTIN '.$o->supplier->gstin : '' }}<br>
<span class="muted">Ordered {{ $o->order_date->format('d M Y') }}@if($o->expected_on), expected {{ $o->expected_on->format('d M') }}@endif @if($o->received_at) &middot; received {{ $o->received_at->format('d M Y H:i') }}@endif</span></p>
<div class="tablewrap"><table><thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Cost</th><th class="num">GST %</th><th class="num">Amount</th></tr></thead><tbody>
@foreach ($o->lines as $l)<tr><td>{{ $l->name }}</td><td class="num">{{ rtrim(rtrim((string) $l->quantity, '0'), '.') }}</td><td class="num">{{ number_format($l->unit_cost, 2) }}</td><td class="num">{{ rtrim(rtrim((string) $l->gst_rate, '0'), '.') }}</td><td class="num">{{ number_format($l->total, 2) }}</td></tr>@endforeach
<tr><td colspan="4" class="num">GST</td><td class="num">{{ number_format($o->tax_total, 2) }}</td></tr><tr><th colspan="4" class="num">Total</th><th class="num">&#8377;{{ number_format($o->total, 2) }}</th></tr></tbody></table></div>
@if ($o->status === 'ordered')
<div style="display:flex;gap:8px;margin-top:12px"><form method="post" action="{{ route('admin.purchase.receive', $o) }}">@csrf<button class="btn" type="submit">Goods received - add to stock</button></form>
<form method="post" action="{{ route('admin.purchase.cancel', $o) }}" onsubmit="return confirm('Cancel this order?')">@csrf<button class="btn ghost" type="submit">Cancel order</button></form></div>@endif
</div>
@endsection
