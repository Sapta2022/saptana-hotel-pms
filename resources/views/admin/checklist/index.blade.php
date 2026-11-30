@extends('layouts.admin')
@section('title', 'Go-live checklist')
@section('content')
<div class="topbar"><h1>Go-live checklist</h1>
<form method="post" action="{{ route('admin.checklist.refresh') }}">@csrf<button class="btn" type="submit">Recheck</button></form></div>
<div class="card"><b>{{ $progress['percent'] }}%</b> done ({{ $progress['done'] }} of {{ $progress['total'] }})
<div style="background:#e6ece8;height:10px;border-radius:5px;margin-top:6px"><div style="width:{{ $progress['percent'] }}%;background:#1b8a5a;height:10px;border-radius:5px"></div></div></div>
@foreach ($tasks as $t)
<div class="card" style="display:flex;gap:12px;align-items:center">
    <form method="post" action="{{ route('admin.checklist.toggle', $t) }}">@csrf<button class="btn {{ $t->done ? '' : 'ghost' }}" type="submit" style="min-width:42px">{{ $t->done ? '✓' : '' }}</button></form>
    <div><b>{{ $t->title }}</b>@if(($info[$t->key][2] ?? false))<span class="muted small"> (ticks itself)</span>@endif<br><span class="muted small">{{ $info[$t->key][1] ?? '' }}</span></div>
</div>
@endforeach
@endsection
