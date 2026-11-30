@extends('layouts.admin')
@section('title', 'Group blocks')
@section('content')
<div class="topbar"><h1>Group blocks</h1><a class="btn ghost" href="{{ route('admin.rates.index') }}">Rates & plans</a></div>
<p class="muted">Hold rooms for a wedding, tour or company event. Held rooms leave general sale. Unused rooms go back on sale on the release date.</p>
<div class="card">
<h3>Hold rooms</h3>
<form method="post" action="{{ route('admin.groups.store') }}" class="grid g3">@csrf
    <div class="field"><label>Group name *</label><input name="name" value="{{ old('name') }}" required placeholder="Sen wedding party"></div>
    <div class="field"><label>Room type *</label><select name="room_type_id">@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('room_type_id')==$t->id)>{{ $t->name }}</option>@endforeach</select></div>
    <div class="field"><label>Rooms *</label><input type="number" name="rooms" min="1" value="{{ old('rooms', 3) }}" required></div>
    <div class="field"><label>First night *</label><input type="date" name="start_date" value="{{ old('start_date', today()->addDays(14)->toDateString()) }}" required></div>
    <div class="field"><label>Last night *</label><input type="date" name="end_date" value="{{ old('end_date', today()->addDays(16)->toDateString()) }}" required></div>
    <div class="field"><label>Release unused rooms on</label><input type="date" name="release_date" value="{{ old('release_date', today()->addDays(7)->toDateString()) }}"></div>
    <div class="field"><label>Group rate per night (before GST)</label><input type="number" step="0.01" name="rate" value="{{ old('rate') }}" placeholder="blank = normal rate"></div>
    <div class="field"><label>Company / agent account</label><select name="company_id"><option value="">-</option>@foreach ($companies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    <div class="field"><label>Notes</label><input name="notes" value="{{ old('notes') }}"></div>
    <div><button class="btn" type="submit">Hold rooms</button></div>
</form></div>
<div class="tablewrap"><table>
<thead><tr><th>Group</th><th>Room type</th><th>Nights</th><th>Rooms</th><th>Taken</th><th>Release</th><th>Rate</th><th>Status</th><th></th></tr></thead>
<tbody>
@forelse ($blocks as $b)
<tr><td><b>{{ $b->name }}</b>@if($b->company)<br><span class="muted small">{{ $b->company->name }}</span>@endif</td>
<td>{{ $b->roomType->name }}</td><td>{{ $b->start_date->format('d M') }} to {{ $b->end_date->format('d M') }}</td>
<td>{{ $b->rooms }}</td><td>{{ $b->picked }} / {{ $b->rooms }}</td><td>{{ $b->release_date?->format('d M') ?? '-' }}</td>
<td>{{ $b->rate ? '₹'.number_format($b->rate) : 'normal' }}</td>
<td><span class="badge {{ $b->status === 'held' ? 'b-confirmed' : 'b-cancelled' }}">{{ $b->status }}</span></td>
<td><a href="{{ route('admin.groups.show', $b) }}">Open</a></td></tr>
@empty
<tr><td colspan="9" class="muted">No groups yet.</td></tr>
@endforelse
</tbody></table></div>
@endsection
