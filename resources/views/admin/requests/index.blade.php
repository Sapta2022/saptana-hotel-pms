@extends('layouts.admin')
@section('title', 'Stock requests')
@section('content')
<div class="topbar"><h1>Stock requests</h1></div>
<p class="muted">Need supplies for your department? Ask the store here. The store issues them and the cost is charged to your department.</p>
<div class="grid g2" style="align-items:start">
<div class="card"><h3>Ask the store</h3>
<form method="post" action="{{ route('admin.requests.store') }}">@csrf
<div class="field"><label>Item</label><select name="stock_item_id" required>@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ rtrim(rtrim((string) $i->qty, '0'), '.') ?: 0 }} {{ $i->unit }} in store)</option>@endforeach</select></div>
<div class="field"><label>Quantity</label><input type="number" step="0.01" min="0.01" name="quantity" required></div>
<div class="field"><label>Note</label><input name="note" maxlength="150"></div><button class="btn" type="submit">Send request</button></form></div>
<div class="card"><h3>{{ $handle ? 'All requests' : 'My requests' }}</h3>
@forelse ($requests as $r)
<div class="kcard"><b>{{ rtrim(rtrim((string) $r->quantity, '0'), '.') }} {{ $r->item?->unit }} {{ $r->item?->name }}</b> <span class="badge b-{{ $r->status }}">{{ $r->status }}</span><br>
<span class="small muted">{{ $r->department?->name ?? '-' }} &middot; {{ $r->requester?->name }} &middot; {{ $r->created_at->diffForHumans() }} {{ $r->note }}</span>
@if ($handle && $r->status === 'requested')<div style="display:flex;gap:6px;margin-top:6px"><form method="post" action="{{ route('admin.requests.issue', $r) }}">@csrf<button class="btn sm" type="submit">Issue</button></form>
<form method="post" action="{{ route('admin.requests.reject', $r) }}">@csrf<button class="btn sm ghost" type="submit">Decline</button></form></div>@endif</div>
@empty<p class="muted">No requests yet.</p>@endforelse</div></div>
@endsection
