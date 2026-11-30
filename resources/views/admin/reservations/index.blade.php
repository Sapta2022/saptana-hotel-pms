@extends('layouts.admin')
@section('title', 'Reservations')
@section('content')
<div class="topbar"><h1>Reservations</h1><div><a class="btn ghost" href="{{ route('admin.export.reservations', request()->only('date')) }}">Export CSV</a> <a class="btn ghost" href="{{ route('admin.reservations.create', ['walkin' => 1]) }}">Walk-in</a> <a class="btn" href="{{ route('admin.reservations.create') }}">+ New booking</a></div></div>
<form class="toolbar" method="get">
    <div class="field"><label>Search</label><input name="q" value="{{ request('q') }}" placeholder="Reference, name, phone"></div>
    <div class="field"><label>Status</label><select name="status"><option value="">All</option>@foreach (['pending','confirmed','checked_in','checked_out','cancelled','no_show'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
    <div class="field"><label>Source</label><select name="source"><option value="">All</option>@foreach (['website','direct','walk_in','phone','ota','corporate','agent'] as $s)<option value="{{ $s }}" @selected(request('source')===$s)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
    <div class="field"><label>Staying on</label><input type="date" name="date" value="{{ request('date') }}"></div>
    <button class="btn ghost" type="submit">Filter</button>
</form>
<div class="tablewrap"><table>
<thead><tr><th>Ref</th><th>Guest</th><th>Room</th><th>Stay</th><th>Source</th><th>Status</th><th class="num">Total</th></tr></thead>
<tbody>
@forelse ($rows as $r)
<tr><td><a href="{{ route('admin.reservations.show', $r) }}"><b>{{ $r->reference }}</b></a></td>
<td>{{ $r->guest?->name }}<div class="muted small">{{ $r->guest?->phone }}</div></td>
<td>{{ $r->roomType->name }}@if($r->room) <span class="muted">#{{ $r->room->number }}</span>@endif</td>
<td>{{ $r->check_in->format('d M') }} &rarr; {{ $r->check_out->format('d M Y') }}</td>
<td>{{ str_replace('_',' ',$r->source) }}</td>
<td><span class="badge b-{{ $r->status }}">{{ str_replace('_',' ',$r->status) }}</span></td>
<td class="num">&#8377;{{ number_format($r->total_amount, 2) }}</td></tr>
@empty<tr><td colspan="7" class="muted center">No reservations found.</td></tr>@endforelse
</tbody></table></div>
{{ $rows->links() }}
@endsection
