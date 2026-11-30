@extends('layouts.admin')
@section('title', 'Kitchen')
@section('content')
<div class="topbar"><h1>Kitchen <span class="muted small">refreshes every 20 seconds</span></h1><a class="btn ghost" href="{{ route('admin.pos.menu') }}">Sold-out toggles</a></div>
<script>setTimeout(function(){location.reload()},20000)</script>
<div class="grid g3">
@forelse($orders as $o)
<div class="card" style="border-top:4px solid {{ $o->status==='ready' ? '#1b8a5a' : '#d49a00' }}">
    <h3>{{ $o->room ? 'Room '.$o->room->number : ($o->table_label ?: \App\Services\OrderService::TYPES[$o->type]) }} <span class="muted small">{{ $o->number }}</span></h3>
    <div class="small muted">{{ $o->updated_at->diffForHumans() }} &middot; {{ $o->status }}</div>
    @foreach($o->items->whereNotNull('sent_at') as $l)<div><b>{{ $l->quantity }} &times;</b> {{ $l->name }}@if($l->note) <span class="muted small">({{ $l->note }})</span>@endif</div>@endforeach
    @if($o->notes)<div class="small" style="color:#c0392b">Note: {{ $o->notes }}</div>@endif
    <div style="margin-top:8px;display:flex;gap:6px">
    @if($o->status==='sent')<form method="post" action="{{ route('admin.pos.advance', [$o,'ready']) }}">@csrf<button class="btn alt" type="submit">Ready</button></form>@endif
    <form method="post" action="{{ route('admin.pos.advance', [$o,'served']) }}">@csrf<button class="btn ghost" type="submit">Served</button></form></div>
</div>
@empty<p class="muted">No orders waiting.</p>@endforelse
</div>
@endsection
