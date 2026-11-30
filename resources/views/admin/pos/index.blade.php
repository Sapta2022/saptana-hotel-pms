@extends('layouts.admin')
@section('title', 'Restaurant orders')
@section('content')
@php $inr = fn ($v) => \App\Support\Money::inr($v); @endphp
<div class="topbar"><h1>Restaurant &amp; room service</h1><div>
    <a class="btn ghost" href="{{ route('admin.pos.kitchen') }}">Kitchen screen</a>
    <a class="btn ghost" href="{{ route('admin.pos.menu') }}">Sold-out toggles</a>
    <a class="btn ghost" href="{{ route('admin.resource.index', 'menu-items') }}">Edit menu &amp; prices</a></div></div>
<div class="stats">
    <div class="stat"><b>{{ $orders->whereIn('status', ['open','sent','ready','served'])->count() }}</b><span>Live orders</span></div>
    <div class="stat"><b>{{ $inr($todayTotal) }}</b><span>Billed today (incl. GST)</span></div>
</div>
<div class="grid g2" style="align-items:start">
<div class="card"><h3>New order</h3>
<form method="post" action="{{ route('admin.pos.store') }}">@csrf
    <div class="grid g3">
        <div class="field"><label>Type</label><select name="type" id="otype" onchange="document.getElementById('tbl').style.display=this.value==='room_service'?'none':'block';document.getElementById('rm').style.display=this.value==='room_service'?'block':'none'">
            @foreach(\App\Services\OrderService::TYPES as $k=>$l)<option value="{{ $k }}" @selected(old('type')===$k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field" id="tbl"><label>Table / name</label><input name="table_label" value="{{ old('table_label') }}" placeholder="T4"></div>
        <div class="field" id="rm" style="display:none"><label>Room</label><select name="room_id"><option value="">Choose</option>@foreach($inHouse as $x)<option value="{{ $x->room_id }}">{{ $x->room->number }} - {{ $x->guest?->name }}</option>@endforeach</select></div>
    </div>
    <div class="field"><label>Note</label><input name="notes" placeholder="Allergy, timing..."></div>
    <button class="btn" type="submit">Start order</button></form></div>
<div class="card"><h3>Orders</h3>
<form method="get" class="toolbar"><div class="field"><select name="show" onchange="this.form.submit()">@foreach(['live'=>'Live','today'=>'Today (all)','all'=>'Latest 80'] as $k=>$l)<option value="{{ $k }}" @selected($show===$k)>{{ $l }}</option>@endforeach</select></div></form>
@forelse($orders as $o)
<div class="kcard"><a href="{{ route('admin.pos.show', $o) }}"><b>{{ $o->number }}</b></a>
    <span class="badge b-{{ in_array($o->status, ['billed','served']) ? 'done' : ($o->status==='cancelled' ? 'void' : ($o->status==='ready' ? 'confirmed' : 'pending')) }}">{{ $o->status }}</span>
    <span class="muted small">{{ \App\Services\OrderService::TYPES[$o->type] }} {{ $o->room ? '- room '.$o->room->number : ($o->table_label ? '- '.$o->table_label : '') }}</span>
    <span style="float:right">{{ $inr($o->total) }}</span></div>
@empty<p class="muted">No orders.</p>@endforelse</div>
</div>
@endsection
