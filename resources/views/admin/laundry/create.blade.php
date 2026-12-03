@extends('layouts.admin')
@section('title', 'New laundry order')
@section('content')
<div class="topbar"><h1>New laundry order</h1><a class="btn ghost" href="{{ route('admin.laundry.index') }}">Back</a></div>
<form method="post" action="{{ route('admin.laundry.store') }}" class="grid g2" style="align-items:start">@csrf
<div class="card">
    <div class="field"><label>Whose laundry?</label>
        @foreach (\App\Services\LaundryService::KINDS as $k => $v)<label style="font-weight:400;display:block"><input type="radio" name="kind" value="{{ $k }}" @checked(old('kind', 'guest') === $k)> {{ $v }}</label>@endforeach</div>
    <div class="field"><label>Room (in-house guest)</label><select name="room_id"><option value="">-</option>@foreach ($inHouse as $x)<option value="{{ $x->room_id }}" @selected(old('room_id') == $x->room_id)>Room {{ $x->room->number }} - {{ $x->guest?->name }}</option>@endforeach</select></div>
    <div class="grid g2"><div class="field"><label>Customer name (outside customer)</label><input name="customer_name" value="{{ old('customer_name') }}"></div>
    <div class="field"><label>Phone</label><input name="customer_phone" value="{{ old('customer_phone') }}"></div></div>
    <div class="field"><label>Service</label><select name="service">@foreach (config('hotel.laundry_services') as $k => $v)<option value="{{ $k }}" @selected(old('service') === $k)>{{ $v }}@if($k === 'express') (+{{ config('hotel.laundry_express_percent') }}%)@endif</option>@endforeach</select></div>
    <div class="field"><label>Notes</label><textarea name="notes">{{ old('notes') }}</textarea></div>
    <button class="btn" type="submit">Receive order</button>
</div>
<div class="card"><h3>Items (guests and customers)</h3>
    <div class="tablewrap"><table><thead><tr><th>Item</th><th class="num">Price</th><th style="width:90px">Qty</th></tr></thead><tbody>
    @forelse ($prices as $p)<tr><td>{{ $p->name }}</td><td class="num">&#8377;{{ number_format($p->price, 2) }}</td><td><input type="number" min="0" max="99" name="qty[{{ $p->id }}]" value="{{ old('qty.'.$p->id, 0) }}"></td></tr>
    @empty<tr><td colspan="3" class="muted">No prices yet. <a href="{{ route('admin.resource.create', 'laundry-prices') }}">Add the price list</a>.</td></tr>@endforelse</tbody></table></div>
    <h3 style="margin-top:14px">Hotel linen (no charge)</h3>
    <div class="grid g2">@foreach (['Bed sheet', 'Pillow cover', 'Bath towel', 'Hand towel', 'Duvet cover', 'Table cloth', 'Napkin', 'Curtain'] as $n)<div class="field"><label style="font-weight:400">{{ $n }}</label><input type="number" min="0" max="999" name="linen[{{ $n }}]" value="{{ old('linen.'.$n, 0) }}"></div>@endforeach</div>
</div></form>
@endsection
