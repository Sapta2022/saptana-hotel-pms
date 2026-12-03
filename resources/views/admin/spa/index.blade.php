@extends('layouts.admin')
@section('title', 'Spa schedule')
@section('content')
<div class="topbar"><h1>Spa &amp; wellness</h1><div>
    <a class="btn ghost" href="{{ route('admin.resource.index', 'spa-treatments') }}">Treatments &amp; prices</a>
    <a class="btn" href="{{ route('admin.spa.create') }}">+ New booking</a></div></div>
<div class="toolbar"><a class="btn sm ghost" href="?date={{ $day->copy()->subDay()->toDateString() }}">&larr;</a><b>{{ $day->format('l, d M Y') }}</b><a class="btn sm ghost" href="?date={{ $day->copy()->addDay()->toDateString() }}">&rarr;</a>
    <a class="btn sm ghost" href="?date={{ today()->toDateString() }}">Today</a>@if($mine)<span class="muted small">Showing your own bookings</span>@endif</div>
@if ($therapists->isEmpty())<div class="flash err">No therapists yet. Add a login with the Spa role under <a href="{{ route('admin.departments.index') }}">Departments &amp; logins</a>.</div>@endif
<div class="grid g3">
@foreach ($therapists as $t)
    @continue($mine && $t->id !== auth()->id())
    <div class="card"><h3>{{ $t->name }}</h3>
    @forelse ($bookings->where('therapist_id', $t->id) as $b)
        <div class="kcard"><a href="{{ route('admin.spa.show', $b) }}"><b>{{ $b->starts_at->format('H:i') }}-{{ $b->ends_at->format('H:i') }}</b></a> <span class="badge b-{{ $b->status }}">{{ str_replace('_', ' ', $b->status) }}</span><br>
        {{ $b->treatment?->name }}<br><span class="small muted">{{ $b->room ? 'Room '.$b->room->number.' - ' : '' }}{{ $b->customer_name }}</span></div>
    @empty<p class="muted small">Free all day.</p>@endforelse</div>
@endforeach
</div>
@if ($bookings->whereNull('therapist_id')->count())
<div class="card" style="margin-top:12px"><h3>No therapist assigned</h3>@foreach ($bookings->whereNull('therapist_id') as $b)<div class="kcard"><a href="{{ route('admin.spa.show', $b) }}">{{ $b->number }}</a> {{ $b->starts_at->format('H:i') }} {{ $b->treatment?->name }} - {{ $b->customer_name }}</div>@endforeach</div>@endif
@endsection
