@extends('layouts.admin')
@section('title', 'Folio '.$r->reference)
@section('content')
@php
    $inr = fn ($v) => \App\Support\Money::inr($v);
    $open = $r->status === 'checked_in';
@endphp
<div class="topbar"><h1>Folio: {{ $r->guest?->name }} <span class="muted">{{ $r->reference }} @if($r->room)&middot; room {{ $r->room->number }}@endif</span></h1>
    <div><a class="btn ghost" href="{{ route('admin.reservations.show', $r) }}">Back to booking</a>
    @if($open)<a class="btn alt" href="{{ route('admin.checkout.form', $r) }}">Check out</a>@endif</div></div>

<div class="stats">
    <div class="stat"><b>{{ $inr($r->total_amount) }}</b><span>Room &amp; add-ons (incl. GST)</span></div>
    <div class="stat"><b>{{ $inr($r->extrasTotal()) }}</b><span>Extra charges</span></div>
    <div class="stat"><b>{{ $inr($r->paid()) }}</b><span>Received / credited</span></div>
    <div class="stat"><b style="color:{{ $r->balance() > 0.009 ? '#c0392b' : '#1b8a5a' }}">{{ $inr($r->balance()) }}</b><span>Balance</span></div>
</div>
<p class="muted small">Business date: <b>{{ $businessDate->format('d M Y') }}</b>. New charges go on this date; days closed by night audit cannot be changed.</p>

<div class="grid g2" style="align-items:start">
<div class="card">
    <h3>Charges after booking</h3>
    <div class="tablewrap"><table>
    <thead><tr><th>Date</th><th>Item</th><th class="num">Qty</th><th class="num">Total</th><th>Bill</th><th></th></tr></thead>
    <tbody>
    @forelse ($items as $i)
        <tr style="{{ $i->voided ? 'opacity:.5;text-decoration:line-through' : '' }}">
            <td>{{ $i->posted_on->format('d M') }}</td>
            <td>{{ $i->description }}<div class="muted small">{{ config('hotel.folio_categories.'.$i->category, $i->category) }} &middot; GST {{ rtrim(rtrim(number_format($i->tax_rate,2),'0'),'.') }}%@if($i->voided) &middot; void: {{ $i->void_reason }}@endif</div></td>
            <td class="num">{{ $i->quantity }}</td><td class="num">{{ number_format($i->total, 2) }}</td>
            <td>
                @if(! $i->voided && ! $i->invoice_id)
                <form method="post" action="{{ route('admin.folio.move', $i) }}" style="display:flex;gap:4px">@csrf
                    <select name="split_no" onchange="this.form.submit()" style="width:62px">@foreach(range(1, max(3, max($splits))) as $n)<option value="{{ $n }}" @selected($i->split_no==$n)>{{ $n }}</option>@endforeach</select></form>
                @else {{ $i->split_no }}@endif
            </td>
            <td>
                @if(! $i->voided && ! $i->invoice_id)
                <form method="post" action="{{ route('admin.folio.void', $i) }}" style="display:flex;gap:4px">@csrf
                    <input name="reason" placeholder="Reason" required style="width:90px"><button class="btn sm danger" type="submit">Void</button></form>
                @endif
            </td>
        </tr>
    @empty<tr><td colspan="6" class="muted center">No extra charges yet.</td></tr>@endforelse
    </tbody></table></div>

    @if($open)
    <h3 style="margin-top:16px">Post a charge</h3>
    <form method="post" action="{{ route('admin.folio.post', $r) }}">@csrf
        <div class="grid g3">
            <div class="field"><label>Category</label><select name="category">@foreach(config('hotel.folio_categories') as $k => $l)<option value="{{ $k }}" @selected(old('category')===$k)>{{ $l }}</option>@endforeach</select></div>
            <div class="field"><label>Description</label><input name="description" value="{{ old('description') }}" required></div>
            <div class="field"><label>Bill no.</label><input type="number" name="split_no" min="1" max="5" value="{{ old('split_no', 1) }}"></div>
            <div class="field"><label>Quantity</label><input type="number" name="quantity" min="1" value="{{ old('quantity', 1) }}" required></div>
            <div class="field"><label>Price each (before GST)</label><input type="number" step="0.01" min="0" name="unit_price" value="{{ old('unit_price') }}" required></div>
            <div class="field"><label>GST % (blank = default)</label><input type="number" step="0.01" min="0" max="28" name="tax_rate" value="{{ old('tax_rate') }}"></div>
        </div>
        <button class="btn" type="submit">Post charge</button>
    </form>
    @endif
</div>

<div class="card">
    <h3>Bills &amp; invoices</h3>
    <p class="small muted">Put charges on different bill numbers to split the bill (for example room on the company, food on the guest). Each bill gets its own GST invoice.</p>
    @if($open || $r->status === 'checked_out')
    <form method="post" action="{{ route('admin.folio.room-split', $r) }}" class="toolbar">@csrf
        <div class="field"><label>Room &amp; add-ons are on bill</label><input type="number" name="room_split_no" min="1" max="5" value="{{ $r->room_split_no ?: 1 }}" style="width:80px"></div>
        <button class="btn sm ghost" type="submit">Set</button></form>
    @endif
    @foreach ($splits as $s)
        @php
            $inv = $invoices->where('split_no', $s)->where('status', 'issued')->first();
            $lines = \App\Services\FolioService::linesForSplit($r, $s);
            $tot = collect($lines)->sum(fn ($l) => $l['taxable'] + $l['tax']);
        @endphp
        <div style="border:1px solid #e4e7ee;border-radius:8px;padding:10px;margin-bottom:10px">
            <b>Bill {{ $s }}</b> <span class="muted">&middot; {{ count($lines) }} lines &middot; {{ $inr($tot) }}</span>
            @if($inv)
                <div><a href="{{ route('admin.invoices.show', $inv) }}">{{ $inv->number }}</a> <span class="badge b-confirmed">issued</span> to {{ $inv->bill_to_name }}</div>
            @elseif($lines)
                <form method="post" action="{{ route('admin.folio.invoice', [$r, $s]) }}" class="toolbar" style="margin-top:6px">@csrf
                    <div class="field"><label>Bill to</label><input name="bill_to_name" placeholder="{{ $r->guest?->name }}" style="width:150px"></div>
                    <div class="field"><label>GSTIN</label><input name="bill_to_gstin" style="width:140px"></div>
                    <div class="field"><label>Company</label><select name="company_id"><option value="">-</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($r->company_id==$c->id)>{{ $c->name }}</option>@endforeach</select></div>
                    <button class="btn sm" type="submit">Issue invoice</button></form>
            @endif
        </div>
    @endforeach
    <h3 style="margin-top:12px">Payments</h3>
    @forelse ($r->payments()->where('status','paid')->orderBy('paid_at')->get() as $p)
        <div class="small">{{ optional($p->paid_at)->format('d M H:i') }} &middot; {{ $p->type }} ({{ str_replace('_',' ',$p->method) }}) <b>{{ $p->type === 'refund' ? '-' : '' }}{{ number_format($p->amount, 2) }}</b></div>
    @empty<div class="muted small">None yet.</div>@endforelse
</div>
</div>
@endsection
