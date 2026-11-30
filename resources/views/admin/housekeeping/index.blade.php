@extends('layouts.admin')
@section('title', 'Housekeeping')
@section('content')
@php $isSup = auth()->user()->hasRole('manager', 'front_desk'); @endphp
<div class="topbar"><h1>Housekeeping</h1><div>
    <a class="btn ghost" href="{{ route('admin.housekeeping.index', $mine ? [] : ['mine' => 1]) }}">{{ $mine ? 'Show all tasks' : 'Only my tasks' }}</a>
    @if($isSup)<form method="post" action="{{ route('admin.housekeeping.plan') }}" style="display:inline">@csrf<button class="btn" type="submit">Plan today's cleaning</button></form>@endif</div></div>
<div class="stats">
    <div class="stat"><b style="color:#c0392b">{{ $counts['dirty'] ?? 0 }}</b><span>Dirty</span></div>
    <div class="stat"><b style="color:#d49a00">{{ $counts['clean'] ?? 0 }}</b><span>Clean, to inspect</span></div>
    <div class="stat"><b style="color:#1b8a5a">{{ $counts['inspected'] ?? 0 }}</b><span>Ready to sell</span></div>
    <div class="stat"><b>{{ $counts['out_of_order'] ?? 0 }}</b><span>Out of order</span></div>
    <div class="stat"><b>{{ $open->count() }}</b><span>Open tasks</span></div>
</div>

@foreach ($rooms as $floor => $list)
    <h3 style="margin:14px 0 6px">{{ is_numeric($floor) ? 'Floor '.$floor : $floor }}</h3>
    <div class="rooms">
    @foreach ($list as $rm)
        <div class="rtile s-{{ $rm->status }}">
            <b>{{ $rm->number }}</b> <span class="muted small">{{ $rm->roomType?->name }}</span><br>
            <span class="badge b-{{ $rm->status }}">{{ str_replace('_', ' ', $rm->status) }}</span>
            @if(in_array($rm->id, $occupied))<span class="small">in house</span>@elseif(in_array($rm->id, $arriving))<span class="small">arriving</span>@endif
            @if($rm->status !== 'out_of_order')
            <form method="post" action="{{ route('admin.housekeeping.room-status', $rm) }}">@csrf
                <select name="status" onchange="this.form.submit()">@foreach(['dirty'=>'Dirty','clean'=>'Clean','inspected'=>'Inspected'] as $k=>$l)<option value="{{ $k }}" @selected($rm->status===$k)>{{ $l }}</option>@endforeach</select></form>
            @endif
        </div>
    @endforeach
    </div>
@endforeach

@if($isSup && $toInspect->count())
<div class="card" style="margin-top:16px"><h3>Waiting for inspection</h3>
@foreach($toInspect as $rm)
    <form method="post" action="{{ route('admin.housekeeping.inspect', $rm) }}" class="toolbar">@csrf
        <b style="min-width:60px">Room {{ $rm->number }}</b><input name="note" placeholder="Note (if failing)" style="width:200px">
        <button class="btn sm alt" name="result" value="pass" type="submit">Pass</button><button class="btn sm danger" name="result" value="fail" type="submit">Fail</button></form>
@endforeach</div>
@endif

<h3 style="margin-top:18px">Open tasks</h3>
<div class="tablewrap"><table>
<thead><tr><th>Room</th><th>Task</th><th>Priority</th><th>Assigned</th><th>Checklist</th><th>Status</th><th></th></tr></thead>
<tbody>
@forelse($open as $t)
@php $done = collect($t->checklist ?? [])->where('done', true)->count(); $all = count($t->checklist ?? []); @endphp
<tr><td><b>{{ $t->room?->number }}</b></td>
<td>{{ \App\Services\HousekeepingService::TYPES[$t->type] ?? $t->type }}<div class="muted small">{{ str_replace('_',' ',$t->source) }} {{ $t->notes }}</div></td>
<td class="pri-{{ $t->priority }}">{{ $t->priority }}</td>
<td>@if($isSup)<form method="post" action="{{ route('admin.housekeeping.assign', $t) }}">@csrf<select name="assigned_to" onchange="this.form.submit()"><option value="">Unassigned</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected($t->assigned_to==$s->id)>{{ $s->name }}</option>@endforeach</select></form>@else {{ $t->assignee?->name ?? 'Unassigned' }}@endif</td>
<td>{{ $all ? $done.'/'.$all : '-' }}</td>
<td><span class="badge b-{{ $t->status }}">{{ str_replace('_',' ',$t->status) }}</span></td>
<td style="white-space:nowrap">
    @if($t->status==='pending')<form method="post" action="{{ route('admin.housekeeping.start', $t) }}" style="display:inline">@csrf<button class="btn sm" type="submit">Start</button></form>@endif
    @if($isSup)<form method="post" action="{{ route('admin.housekeeping.complete', $t) }}" style="display:inline" data-confirm="Mark room {{ $t->room?->number }} as done?">@csrf<input type="hidden" name="force" value="1"><button class="btn sm alt" type="submit">Done</button></form>
    <form method="post" action="{{ route('admin.housekeeping.skip', $t) }}" style="display:inline-flex;gap:3px">@csrf<input name="reason" placeholder="Skip reason" required style="width:100px"><button class="btn sm ghost" type="submit">Skip</button></form>@endif
</td></tr>
@empty<tr><td colspan="7" class="muted center">No open tasks. Use "Plan today's cleaning" or add one below.</td></tr>@endforelse
</tbody></table></div>

@if($isSup)
<div class="card" style="margin-top:16px"><h3>Add a task</h3>
<form method="post" action="{{ route('admin.housekeeping.store') }}">@csrf
<div class="grid g3">
    <div class="field"><label>Room</label><select name="room_id">@foreach($allRooms as $rm)<option value="{{ $rm->id }}">{{ $rm->number }} ({{ $rm->status }})</option>@endforeach</select></div>
    <div class="field"><label>Type</label><select name="type">@foreach(\App\Services\HousekeepingService::TYPES as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label>Priority</label><select name="priority">@foreach(\App\Services\HousekeepingService::PRIORITIES as $k=>$l)<option value="{{ $k }}" @selected($k==='normal')>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label>Assign to</label><select name="assigned_to"><option value="">Auto (least busy)</option>@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
    <div class="field" style="grid-column:span 2"><label>Note</label><input name="notes" placeholder="Optional"></div>
</div><button class="btn" type="submit">Add task</button></form></div>
@endif

<h3 style="margin-top:18px">Finished today</h3>
<div class="tablewrap"><table><thead><tr><th>Room</th><th>Task</th><th>By</th><th>Finished</th></tr></thead><tbody>
@forelse($doneToday as $t)<tr><td>{{ $t->room?->number }}</td><td>{{ \App\Services\HousekeepingService::TYPES[$t->type] ?? $t->type }}</td><td>{{ $t->assignee?->name ?? '-' }}</td><td>{{ $t->completed_at->format('H:i') }}</td></tr>
@empty<tr><td colspan="4" class="muted center">Nothing finished yet today.</td></tr>@endforelse</tbody></table></div>
@endsection
