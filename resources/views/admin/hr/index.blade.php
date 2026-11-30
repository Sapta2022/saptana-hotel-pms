@extends('layouts.admin')
@section('title', 'Staff & HR')
@section('content')
<div class="topbar"><h1>Staff today <span class="muted small">{{ today()->format('D d M') }}</span></h1></div>
@include('admin.hr._nav')
@if($pendingLeave)<div class="flash" style="background:#fff1d6;color:#8a5b00">{{ $pendingLeave }} leave request(s) waiting. <a href="{{ route('admin.hr.leave') }}">Review</a></div>@endif
<div class="tablewrap"><table>
<thead><tr><th>Staff</th><th>Role</th><th>Shift today</th><th>In</th><th>Out</th><th>Flags</th></tr></thead><tbody>
@foreach($staff as $u)
@php $recs = $records[$u->id] ?? collect(); $rec = $recs->first(); $sh = $shifts[$u->id] ?? null; @endphp
<tr><td><b>{{ $u->name }}</b><div class="muted small">{{ $u->designation }}</div></td><td>{{ $u->roleLabel() }}</td>
<td>@if(in_array($u->id, $onLeave))<span class="badge b-approved">on leave</span>@elseif($sh){{ config('hotel.shifts.'.$sh->shift.'.0') }} {{ $sh->starts_at ? $sh->starts_at.'-'.$sh->ends_at : '' }}@else<span class="muted">-</span>@endif</td>
<td>{{ $rec?->clock_in?->format('H:i') ?? '-' }}</td><td>{{ $rec?->clock_out?->format('H:i') ?? ($rec ? 'on duty' : '-') }}</td>
<td class="small">@if($rec && ($late = \App\Services\AttendanceService::lateMinutes($rec)))<span class="badge b-pending">late {{ $late }} min</span> @endif
@if($rec && $rec->in_on_site === false)<span class="badge b-urgent">off site{{ $rec->in_distance_m ? ' '.$rec->in_distance_m.' m' : ' / no location' }}</span>@endif
@if(! $rec && $sh && $sh->shift !== 'off' && ! in_array($u->id, $onLeave))<span class="badge b-no_show">not in yet</span>@endif</td></tr>
@endforeach</tbody></table></div>

<div class="card" style="margin-top:16px"><h3>Attendance location</h3>
<p class="muted small">Staff share their phone location when they clock in. Set the hotel's position so we can flag anyone clocking in from elsewhere. Phone location can be faked, so treat flags as a prompt to ask, not as proof.</p>
<form method="post" action="{{ route('admin.hr.location') }}" class="toolbar">@csrf
    <div class="field"><label>Latitude</label><input name="latitude" id="lat" value="{{ old('latitude', $hotel->latitude) }}" style="width:130px"></div>
    <div class="field"><label>Longitude</label><input name="longitude" id="lng" value="{{ old('longitude', $hotel->longitude) }}" style="width:130px"></div>
    <div class="field"><label>Allowed distance (m)</label><input type="number" name="attendance_radius_m" value="{{ old('attendance_radius_m', $hotel->attendance_radius_m ?: 150) }}" min="30" max="2000" style="width:110px"></div>
    <button class="btn sm ghost" type="button" onclick="navigator.geolocation.getCurrentPosition(function(p){document.getElementById('lat').value=p.coords.latitude.toFixed(6);document.getElementById('lng').value=p.coords.longitude.toFixed(6);},function(){alert('Location was not shared.')})">Use my current location</button>
    <button class="btn sm" type="submit">Save</button></form>
<p class="small">{{ $site ? 'Set: clock-ins are checked within '.$site['radius'].' m.' : 'Not set: clock-ins are recorded but not checked against a place.' }}</p></div>
@endsection
