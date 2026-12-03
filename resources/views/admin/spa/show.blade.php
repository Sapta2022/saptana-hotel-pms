@extends('layouts.admin')
@section('title', $b->number)
@section('content')
<div class="topbar"><h1>{{ $b->number }} <span class="badge b-{{ $b->status }}">{{ str_replace('_', ' ', $b->status) }}</span></h1><a class="btn ghost" href="{{ route('admin.spa.index', ['date' => $b->starts_at->toDateString()]) }}">Back</a></div>
<div class="grid g2" style="align-items:start">
<div class="card"><p><b>{{ $b->treatment?->name }}</b><br>{{ $b->starts_at->format('D d M, H:i') }} - {{ $b->ends_at->format('H:i') }} &middot; {{ $b->therapist?->name ?? 'no therapist yet' }}</p>
    <p>{{ $b->room ? 'Room '.$b->room->number.' - '.($b->reservation?->guest?->name) : $b->customer_name.' '.$b->customer_phone }}</p>
    @if ($b->notes)<p>{{ $b->notes }}</p>@endif
    <div class="tablewrap"><table><tbody><tr><td>Price</td><td class="num">{{ number_format($b->price, 2) }}</td></tr><tr><td>GST</td><td class="num">{{ number_format($b->tax_total, 2) }}</td></tr><tr><th>Total</th><th class="num">&#8377;{{ number_format($b->total, 2) }}</th></tr></tbody></table></div></div>
<div class="card"><h3>Next steps</h3>
    @if (! in_array($b->status, ['completed', 'cancelled', 'no_show']))
        @if ($b->status === 'booked')<form method="post" action="{{ route('admin.spa.status', [$b, 'in_progress']) }}" style="margin-bottom:8px">@csrf<button class="btn" type="submit">Start session</button></form>@endif
        @if (! $b->charged)
            <div class="kcard"><b>Bill it</b><br>
            @if ($b->kind === 'guest')<form method="post" action="{{ route('admin.spa.charge', $b) }}" style="margin:6px 0">@csrf<button class="btn alt" type="submit">Charge to room {{ $b->room?->number }}</button></form>@endif
            <form method="post" action="{{ route('admin.spa.charge', $b) }}" style="display:flex;gap:6px;margin-top:6px">@csrf<select name="payment_method" style="width:auto"><option>cash</option><option>upi</option><option>card</option></select><button class="btn ghost" type="submit">Paid at counter</button></form></div>
        @else<p><span class="badge b-paid">billed</span> {{ $b->payment_method ? 'paid by '.$b->payment_method : 'on room '.$b->room?->number }}</p>
            <form method="post" action="{{ route('admin.spa.status', [$b, 'completed']) }}">@csrf<button class="btn" type="submit">Mark completed</button></form>@endif
        <div style="margin-top:12px;display:flex;gap:6px">
        @if (! $b->charged)<form method="post" action="{{ route('admin.spa.status', [$b, 'cancelled']) }}" onsubmit="return confirm('Cancel this booking?')">@csrf<button class="btn sm danger" type="submit">Cancel</button></form>@endif
        <form method="post" action="{{ route('admin.spa.status', [$b, 'no_show']) }}" onsubmit="return confirm('Mark as no-show?')">@csrf<button class="btn sm ghost" type="submit">No show</button></form></div>
    @else<p class="muted">This booking is {{ str_replace('_', ' ', $b->status) }}.</p>@endif
</div></div>
@endsection
