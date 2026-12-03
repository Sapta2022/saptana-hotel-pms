@extends('layouts.admin')
@section('title', $o->number)
@section('content')
<div class="topbar"><h1>{{ $o->number }} <span class="badge b-{{ $o->status }}">{{ $o->status }}</span></h1><div>
    <a class="btn ghost" href="{{ route('admin.laundry.slip', $o) }}" target="_blank">Print slip</a><a class="btn ghost" href="{{ route('admin.laundry.index') }}">Back</a></div></div>
<div class="grid g2" style="align-items:start">
<div class="card">
    <p><b>{{ \App\Services\LaundryService::KINDS[$o->kind] }}</b> &middot; {{ $o->room ? 'Room '.$o->room->number.' - ' : '' }}{{ $o->customer_name ?: 'Hotel linen' }}{{ $o->customer_phone ? ' - '.$o->customer_phone : '' }}<br>
    <span class="muted">{{ config('hotel.laundry_services')[$o->service] ?? $o->service }} &middot; due {{ $o->due_at?->format('d M H:i') }}</span></p>
    @if ($o->notes)<p>{{ $o->notes }}</p>@endif
    <div class="tablewrap"><table><thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th></tr></thead><tbody>
    @foreach ($o->items as $l)<tr><td>{{ $l->name }}</td><td class="num">{{ $l->quantity }}</td><td class="num">{{ number_format($l->unit_price, 2) }}</td><td class="num">{{ number_format($l->total, 2) }}</td></tr>@endforeach
    @if ($o->kind !== 'hotel')<tr><td colspan="3" class="num">GST</td><td class="num">{{ number_format($o->tax_total, 2) }}</td></tr><tr><th colspan="3" class="num">Total</th><th class="num">&#8377;{{ number_format($o->total, 2) }}</th></tr>@endif
    </tbody></table></div>
</div>
<div class="card"><h3>Next steps</h3>
    @if (! in_array($o->status, ['delivered', 'cancelled']))
        @foreach (['washing' => 'received', 'ready' => 'washing', 'delivered' => 'ready'] as $to => $from)
            @if ($o->status === $from)<form method="post" action="{{ route('admin.laundry.advance', [$o, $to]) }}" style="margin-bottom:8px">@csrf<button class="btn" type="submit">Mark {{ $to }}</button></form>@endif
        @endforeach
        @if ($o->kind !== 'hotel' && ! $o->charged)
            <div class="kcard"><b>Bill it</b><br>
            @if ($o->kind === 'guest')<form method="post" action="{{ route('admin.laundry.charge', $o) }}" style="margin:6px 0">@csrf<button class="btn alt" type="submit">Charge to room {{ $o->room?->number }}</button></form>@endif
            <form method="post" action="{{ route('admin.laundry.charge', $o) }}" style="display:flex;gap:6px;margin-top:6px">@csrf<select name="payment_method" style="width:auto"><option>cash</option><option>upi</option><option>card</option></select><button class="btn ghost" type="submit">Paid at counter</button></form></div>
        @elseif ($o->kind !== 'hotel')<p><span class="badge b-paid">billed</span> {{ $o->payment_method ? 'paid by '.$o->payment_method : 'on room '.$o->room?->number }}</p>@endif
        @if (! $o->charged || $o->kind === 'hotel')<form method="post" action="{{ route('admin.laundry.cancel', $o) }}" onsubmit="return confirm('Cancel this order?')" style="margin-top:10px">@csrf<button class="btn sm danger" type="submit">Cancel order</button></form>@endif
    @else<p class="muted">This order is {{ $o->status }}.</p>@endif
</div></div>
@endsection
