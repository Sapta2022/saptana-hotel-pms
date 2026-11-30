@extends('layouts.admin')
@section('title', 'Dashboard')
@section('content')
<div class="topbar"><h1>Today, {{ now()->format('D d M Y') }}</h1>
    @if (\App\Support\Access::allows(auth()->user(), 'reservations'))<a class="btn" href="{{ route('admin.reservations.create') }}">+ New booking</a>@endif</div>
<div class="stats">@foreach ($stats as $k => $v)<div class="stat"><b>{{ $v }}</b><span>{{ $k }}</span></div>@endforeach</div>
<div class="grid g2">
    <div class="card"><h3>Arrivals today</h3>
        @forelse ($arrivals as $r)
            <div class="kcard"><a href="{{ route('admin.reservations.show', $r) }}"><b>{{ $r->guest?->name }}</b></a> <span class="badge b-{{ $r->status }}">{{ $r->status }}</span><br>
            <span class="small muted">{{ $r->roomType->name }} @if($r->room)- room {{ $r->room->number }}@endif &middot; {{ $r->reference }}</span></div>
        @empty<p class="muted">No arrivals.</p>@endforelse
    </div>
    <div class="card"><h3>Departures today</h3>
        @forelse ($departures as $r)
            <div class="kcard"><a href="{{ route('admin.reservations.show', $r) }}"><b>{{ $r->guest?->name }}</b></a><br>
            <span class="small muted">Room {{ $r->room?->number ?? '-' }} &middot; {{ $r->reference }}</span></div>
        @empty<p class="muted">No departures.</p>@endforelse
    </div>
    <div class="card"><h3>Awaiting confirmation</h3>
        @forelse ($pending as $r)
            <div class="kcard"><a href="{{ route('admin.reservations.show', $r) }}"><b>{{ $r->reference }}</b></a> {{ $r->guest?->name }}<br><span class="small muted">{{ $r->check_in->format('d M') }} - {{ $r->check_out->format('d M') }}</span></div>
        @empty<p class="muted">Nothing waiting.</p>@endforelse
    </div>
    <div class="card"><h3>Alerts</h3>
        @forelse ($alerts as $a)
            <div class="kcard"><b>{{ $a->title }}</b><br><span class="small muted">{{ $a->body }} &middot; {{ $a->created_at->diffForHumans() }}</span></div>
        @empty<p class="muted">No alerts.</p>@endforelse
    </div>
</div>
@endsection
