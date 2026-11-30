@extends('layouts.admin')
@section('title', 'Maintenance')
@section('content')
@php $isMgr = auth()->user()->hasRole('manager', 'maintenance'); @endphp
<div class="topbar"><h1>Maintenance</h1></div>
@if($blocked->count())<div class="flash err">Rooms out of order: <b>{{ $blocked->pluck('number')->join(', ') }}</b>. They are not sold until the ticket is resolved.</div>@endif
<form class="toolbar" method="get"><div class="field"><label>Show</label><select name="status" onchange="this.form.submit()">@foreach(['active'=>'Open and in progress','resolved'=>'Resolved','all'=>'All'] as $k=>$l)<option value="{{ $k }}" @selected($status===$k)>{{ $l }}</option>@endforeach</select></div></form>
<div class="tablewrap"><table>
<thead><tr><th>Issue</th><th>Where</th><th>Priority</th><th>Reported</th><th>Assigned</th><th>Status</th><th></th></tr></thead>
<tbody>
@forelse($tickets as $t)
<tr><td><b>{{ $t->title }}</b>@if($t->blocks_room)<span class="badge b-out_of_order">room blocked</span>@endif<div class="muted small">{{ $t->description }}@if($t->photo_path) <a href="{{ route('admin.maintenance.photo', $t) }}" target="_blank">photo</a>@endif</div>
    @if($t->resolution)<div class="small" style="color:#1b8a5a">Fixed: {{ $t->resolution }}</div>@endif</td>
<td>{{ $t->room ? 'Room '.$t->room->number : $t->area }}</td>
<td class="pri-{{ $t->priority }}">{{ $t->priority }}</td>
<td class="small">{{ $t->created_at->format('d M') }}<br>{{ $t->reporter?->name }}</td>
<td>@if($t->status !== 'resolved' && $isMgr)<form method="post" action="{{ route('admin.maintenance.assign', $t) }}">@csrf<select name="assigned_to" onchange="this.form.submit()"><option value="">Unassigned</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected($t->assigned_to==$s->id)>{{ $s->name }}</option>@endforeach</select></form>@else{{ $t->assignee?->name ?? '-' }}@endif</td>
<td><span class="badge b-{{ $t->status }}">{{ str_replace('_',' ',$t->status) }}</span></td>
<td style="white-space:nowrap">
@if($t->status === 'open' && $isMgr)<form method="post" action="{{ route('admin.maintenance.start', $t) }}" style="display:inline">@csrf<button class="btn sm" type="submit">Start</button></form>@endif
@if($t->status !== 'resolved' && $isMgr)<form method="post" action="{{ route('admin.maintenance.resolve', $t) }}" style="display:inline-flex;gap:3px">@csrf<input name="resolution" placeholder="What was done" required style="width:130px"><button class="btn sm alt" type="submit">Resolve</button></form>@endif
@if($t->status === 'resolved' && auth()->user()->hasRole('manager'))<form method="post" action="{{ route('admin.maintenance.reopen', $t) }}" style="display:inline">@csrf<button class="btn sm ghost" type="submit">Reopen</button></form>@endif
</td></tr>
@empty<tr><td colspan="7" class="muted center">No tickets here.</td></tr>@endforelse
</tbody></table></div>
{{ $tickets->links() }}
<div class="card" style="margin-top:16px"><h3>Report a problem</h3>
<form method="post" action="{{ route('admin.maintenance.store') }}" enctype="multipart/form-data">@csrf
<div class="grid g3">
    <div class="field"><label>What is wrong</label><input name="title" required value="{{ old('title') }}"></div>
    <div class="field"><label>Room</label><select name="room_id"><option value="">Not a room</option>@foreach($rooms as $rm)<option value="{{ $rm->id }}" @selected(old('room_id')==$rm->id)>{{ $rm->number }}</option>@endforeach</select></div>
    <div class="field"><label>Or area</label><input name="area" placeholder="Lobby, kitchen, roof..." value="{{ old('area') }}"></div>
    <div class="field"><label>Priority</label><select name="priority">@foreach(\App\Services\MaintenanceService::PRIORITIES as $k=>$l)<option value="{{ $k }}" @selected($k==='normal')>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label>Photo</label><input type="file" name="photo" accept="image/*"></div>
    <div class="field"><label>Details</label><input name="description" value="{{ old('description') }}"></div>
</div>
<label style="font-weight:400"><input type="checkbox" name="blocks_room" value="1"> Take this room out of order until fixed</label>
<p><button class="btn" type="submit">Log ticket</button></p></form></div>
@endsection
