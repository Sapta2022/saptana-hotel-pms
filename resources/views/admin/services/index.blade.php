@extends('layouts.admin')
@section('title', 'Room charges')
@section('content')
<div class="topbar"><h1>Room charges</h1><a class="btn ghost" href="{{ route('admin.resource.index', 'service-items') }}">Edit prices</a></div>
<p class="muted">Post minibar, laundry, spa and transport to an in-house guest's room bill. Prices and GST come from the price list.</p>
<form method="post" action="{{ route('admin.services.store') }}">@csrf
<div class="card" style="margin-bottom:12px"><div class="field"><label>Room</label><select name="reservation_id" required><option value="">Choose a room</option>
    @foreach($inHouse as $x)<option value="{{ $x->id }}" @selected((old('reservation_id', $room) == $x->id))>{{ $x->room->number }} - {{ $x->guest?->name }}</option>@endforeach</select></div></div>
<div class="grid g2">
@foreach($items as $cat => $list)
<div class="card"><h3>{{ config('hotel.folio_categories.'.$cat, ucfirst($cat)) }}</h3>
@foreach($list as $i)<div class="ck"><span style="flex:1">{{ $i->name }} <span class="muted small">{{ number_format($i->price, 0) }} + {{ rtrim(rtrim(number_format($i->gst_rate,2),'0'),'.') }}% GST</span></span><input type="number" min="0" max="99" name="qty[{{ $i->id }}]" value="0" style="width:60px"></div>@endforeach</div>
@endforeach
</div>
<p><button class="btn" type="submit">Post to room bill</button></p></form>
@endsection
