@extends('layouts.admin')
@section('title', 'Banquets & events')
@section('content')
<div class="topbar"><h1>Banquets &amp; events</h1><div>
    <a class="btn ghost" href="{{ route('admin.resource.index', 'banquet-halls') }}">Halls</a>
    <a class="btn" href="{{ route('admin.banquet.create') }}">+ New enquiry / booking</a></div></div>
@if ($halls->isEmpty())<div class="flash err">Add at least one hall to hold dates. <a href="{{ route('admin.resource.create', 'banquet-halls') }}">Add hall</a></div>@endif
<div class="toolbar">
    <a class="btn sm {{ $show === 'month' ? '' : 'ghost' }}" href="?show=month&month={{ $month->format('Y-m') }}">By month</a>
    <a class="btn sm {{ $show === 'open' ? '' : 'ghost' }}" href="?show=open">All open enquiries &amp; bookings</a>
    <a class="btn sm {{ $show === 'all' ? '' : 'ghost' }}" href="?show=all">Everything</a>
    @if ($show === 'month')
        <a class="btn sm ghost" href="?show=month&month={{ $month->copy()->subMonth()->format('Y-m') }}">&larr;</a>
        <b>{{ $month->format('F Y') }}</b>
        <a class="btn sm ghost" href="?show=month&month={{ $month->copy()->addMonth()->format('Y-m') }}">&rarr;</a>
    @endif
</div>
<div class="grid g3" style="margin-bottom:12px">
    @foreach (['enquiry', 'tentative', 'confirmed'] as $st)<div class="card"><div class="muted small">{{ \App\Services\BanquetService::STATUSES[$st] }}</div><h2 style="margin:4px 0">{{ $events->where('status', $st)->count() }}</h2></div>@endforeach
</div>
<div class="tablewrap"><table><thead><tr><th>No.</th><th>Date</th><th>Hall</th><th>Event</th><th>Client</th><th class="num">Guests</th><th class="num">Total</th><th class="num">Balance</th><th>Status</th></tr></thead><tbody>
@forelse ($events as $e)
<tr><td><a href="{{ route('admin.banquet.show', $e) }}">{{ $e->number }}</a></td><td>{{ $e->event_date->format('D d M') }}<br><span class="small muted">{{ $e->start_time }}-{{ $e->end_time }}</span></td>
<td>{{ $e->hall?->name ?? '-' }}</td><td>{{ config('hotel.banquet_types')[$e->type] ?? $e->type }}</td><td>{{ $e->client_name }}<br><span class="small muted">{{ $e->client_phone }}</span></td>
<td class="num">{{ $e->guests }}</td><td class="num">&#8377;{{ number_format($e->total, 2) }}</td><td class="num">&#8377;{{ number_format($e->balance(), 2) }}</td><td><span class="badge b-{{ $e->status }}">{{ $e->status }}</span></td></tr>
@empty<tr><td colspan="9" class="muted">Nothing for this view.</td></tr>@endforelse</tbody></table></div>
@endsection
