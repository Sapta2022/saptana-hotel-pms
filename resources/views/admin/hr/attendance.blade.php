@extends('layouts.admin')
@section('title', 'Attendance')
@section('content')
<div class="topbar"><h1>Attendance</h1></div>
@include('admin.hr._nav')
<form method="get" class="toolbar"><div class="field"><label>Date</label><input type="date" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()"></div></form>
<div class="tablewrap"><table>
<thead><tr><th>Staff</th><th>Shift</th><th>In</th><th>Out</th><th class="num">Hours</th><th>Flags</th><th>Correct</th></tr></thead><tbody>
@forelse($recs as $a)
<tr><td><b>{{ $a->user?->name }}</b></td><td>@php $sh = $shifts[$a->user_id] ?? null; @endphp {{ $sh ? config('hotel.shifts.'.$sh->shift.'.0') : '-' }}</td>
<td>{{ $a->clock_in?->format('H:i') }}</td><td>{{ $a->clock_out?->format('H:i') ?? '-' }}</td><td class="num">{{ \App\Services\AttendanceService::hours($a) ?? '-' }}</td>
<td class="small">@if($late = \App\Services\AttendanceService::lateMinutes($a))<span class="badge b-pending">late {{ $late }} min</span> @endif
@if($a->in_on_site === false)<span class="badge b-urgent">off site{{ $a->in_distance_m ? ' '.$a->in_distance_m.' m' : '' }}</span> @endif
@if(! $a->clock_out && ! $date->isToday())<span class="badge b-no_show">no clock-out</span> @endif
@if($a->note)<div class="muted">{{ $a->note }}</div>@endif</td>
<td><form method="post" action="{{ route('admin.hr.attendance.correct', $a) }}" style="display:flex;gap:3px;flex-wrap:wrap">@csrf
    <input type="time" name="clock_in" value="{{ $a->clock_in?->format('H:i') }}" style="width:90px"><input type="time" name="clock_out" value="{{ $a->clock_out?->format('H:i') }}" style="width:90px">
    <input name="reason" placeholder="Reason" required style="width:110px"><button class="btn sm ghost" type="submit">Save</button></form></td></tr>
@empty<tr><td colspan="7" class="muted center">Nobody has clocked in on this date.</td></tr>@endforelse</tbody></table></div>
@if($missing->count())
<div class="card" style="margin-top:14px"><h3>No record on {{ $date->format('d M') }}</h3>
<form method="post" action="{{ route('admin.hr.attendance.add') }}" class="toolbar">@csrf<input type="hidden" name="date" value="{{ $date->toDateString() }}">
    <div class="field"><label>Staff</label><select name="user_id">@foreach($missing as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
    <div class="field"><label>In</label><input type="time" name="clock_in" required style="width:100px"></div>
    <div class="field"><label>Out</label><input type="time" name="clock_out" style="width:100px"></div>
    <div class="field"><label>Reason</label><input name="reason" required placeholder="Forgot to punch"></div>
    <button class="btn sm" type="submit">Add attendance</button></form></div>
@endif
@endsection
