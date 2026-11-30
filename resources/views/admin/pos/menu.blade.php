@extends('layouts.admin')
@section('title', 'Sold-out toggles')
@section('content')
<div class="topbar"><h1>Today's availability</h1><a class="btn ghost" href="{{ route('admin.resource.index', 'menu-items') }}">Edit menu &amp; prices</a></div>
@foreach($cats as $c)<div class="card" style="margin-bottom:12px"><h3>{{ $c->name }}</h3>
@foreach($c->items as $i)<form method="post" action="{{ route('admin.pos.toggle', $i) }}" class="ck">@csrf<span style="flex:1;{{ $i->available ? '' : 'text-decoration:line-through;opacity:.6' }}">{{ $i->name }}</span><button class="btn sm {{ $i->available ? 'ghost' : 'alt' }}" type="submit">{{ $i->available ? 'Mark sold out' : 'Back on' }}</button></form>@endforeach</div>@endforeach
@endsection
