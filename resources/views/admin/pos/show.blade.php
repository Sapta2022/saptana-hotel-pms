@extends('layouts.admin')
@section('title', 'Order '.$o->number)
@section('content')
@php $inr = fn ($v) => \App\Support\Money::inr($v); $unsent = $o->items->whereNull('sent_at')->count(); @endphp
<div class="topbar"><h1>{{ $o->number }} <span class="badge b-{{ $o->status === 'billed' ? 'done' : ($o->status==='cancelled' ? 'void' : 'pending') }}">{{ $o->status }}</span>
    <span class="muted small">{{ \App\Services\OrderService::TYPES[$o->type] }} {{ $o->room ? '- room '.$o->room->number.' ('.$o->reservation?->guest?->name.')' : ($o->table_label ? '- '.$o->table_label : '') }}</span></h1>
    <a class="btn ghost" href="{{ route('admin.pos.index') }}">All orders</a></div>
@if(session('print_kot'))<script>window.open('{{ route('admin.pos.kot', $o) }}?print=1','kot','width=380,height=600');</script>@endif
<div class="grid g2" style="align-items:start">
<div class="card"><h3>Order</h3>
@if($o->notes)<p class="small">Note: {{ $o->notes }}</p>@endif
<table>
@foreach($o->items as $l)<tr><td>{{ $l->quantity }} &times; {{ $l->name }}@if($l->note)<div class="muted small">{{ $l->note }}</div>@endif @unless($l->sent_at)<span class="badge b-pending">not sent</span>@endunless</td><td class="num">{{ number_format($l->total, 2) }}</td>
<td>@if($live && ! $l->sent_at)<form method="post" action="{{ route('admin.pos.remove', [$o, $l]) }}">@csrf<button class="btn sm ghost" type="submit">&times;</button></form>@endif</td></tr>@endforeach
<tr><td>Subtotal</td><td class="num">{{ number_format($o->subtotal, 2) }}</td><td></td></tr>
<tr><td>GST</td><td class="num">{{ number_format($o->tax_total, 2) }}</td><td></td></tr>
<tr><th>Total</th><th class="num">{{ $inr($o->total) }}</th><td></td></tr></table>
@if($live)
<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px">
    @if($unsent)<form method="post" action="{{ route('admin.pos.send', $o) }}">@csrf<button class="btn" type="submit">Send {{ $unsent }} item(s) to kitchen</button></form>@endif
    @if($o->status==='sent')<form method="post" action="{{ route('admin.pos.advance', [$o, 'ready']) }}">@csrf<button class="btn ghost" type="submit">Mark ready</button></form>@endif
    @if(in_array($o->status, ['sent','ready']))<form method="post" action="{{ route('admin.pos.advance', [$o, 'served']) }}">@csrf<button class="btn ghost" type="submit">Mark served</button></form>@endif
    <a class="btn ghost" href="{{ route('admin.pos.kot', $o) }}" target="_blank">Reprint KOT</a>
</div>
<div class="card" style="margin-top:12px;background:#f7f9fc"><h4 style="margin:0 0 6px">Bill</h4>
    @if($o->reservation_id)
    <form method="post" action="{{ route('admin.pos.billit', $o) }}" style="display:inline" data-confirm="Charge {{ $inr($o->total) }} to room {{ $o->room?->number }}?">@csrf<button class="btn alt" type="submit">Charge to room {{ $o->room?->number }}</button></form> or
    @endif
    <form method="post" action="{{ route('admin.pos.billit', $o) }}" style="display:inline-flex;gap:4px">@csrf<select name="payment_method"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option></select><button class="btn" type="submit">Paid now</button></form>
</div>
<form method="post" action="{{ route('admin.pos.cancel', $o) }}" class="toolbar" style="margin-top:10px" data-confirm="Cancel this order?">@csrf<input name="reason" placeholder="Reason to cancel" required><button class="btn sm danger" type="submit">Cancel order</button></form>
@elseif($o->status==='billed')
<p><a class="btn" href="{{ route('admin.pos.bill', $o) }}" target="_blank">Print bill</a> {{ $o->payment_method ? 'Paid by '.$o->payment_method : 'Charged to room '.$o->room?->number }}</p>
@if(! $o->payment_method && auth()->user()->hasRole('manager'))
<form method="post" action="{{ route('admin.pos.reverse', $o) }}" class="toolbar" data-confirm="Take this off the room bill?">@csrf<input name="reason" placeholder="Reason (wrong room, complaint...)" required><button class="btn sm danger" type="submit">Reverse room charge</button></form>@endif
@elseif($o->status==='cancelled')<p class="muted">Cancelled: {{ $o->cancel_reason }}</p>@endif
</div>
@if($live)
<div class="card"><h3>Menu</h3>
@foreach($menu as $c)
    <h4 style="margin:10px 0 4px">{{ $c->name }}</h4>
    @foreach($c->items as $i)
    <form method="post" action="{{ route('admin.pos.add', $o) }}" class="ck" style="{{ $i->available ? '' : 'opacity:.45' }}">@csrf<input type="hidden" name="menu_item_id" value="{{ $i->id }}">
        <span style="flex:1">{!! $i->veg ? '<span style="color:#1b8a5a">&#9679;</span>' : '<span style="color:#c0392b">&#9679;</span>' !!} {{ $i->name }} <span class="muted small">{{ number_format($i->price, 0) }}{{ $i->available ? '' : ' - sold out' }}</span></span>
        @if($i->available)<input type="number" name="quantity" value="1" min="1" max="99" style="width:55px"><button class="btn sm" type="submit">Add</button>@endif</form>
    @endforeach
@endforeach</div>
@endif
</div>
@endsection
