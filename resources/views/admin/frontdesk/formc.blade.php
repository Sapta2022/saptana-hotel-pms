@extends('layouts.admin')
@section('title', 'Form C')
@section('content')
<div class="topbar"><h1>Form C: foreign guests</h1></div>
<div class="flash" style="background:#fff1d6;color:#8a5b00">Foreign guests must be reported within {{ config('hotel.form_c_hours', 24) }} hours of arrival. This page keeps the details and the deadline and prints a sheet for each guest.
    The report itself is filed on the Bureau of Immigration portal by the hotel, then marked filed here with the reference.</div>
<h3>To be filed</h3>
<div class="tablewrap"><table>
<thead><tr><th>Guest</th><th>Room</th><th>Arrived</th><th>Deadline</th><th></th></tr></thead><tbody>
@forelse ($pending as $r)
@php $left = now()->diffInMinutes($r->form_c_due_at, false); @endphp
<tr><td><b>{{ $r->guest?->name }}</b> <span class="muted small">{{ $r->guest?->nationality }}</span><br><a class="small" href="{{ route('admin.reservations.show', $r) }}">{{ $r->reference }}</a></td>
<td>{{ $r->room?->number }}</td><td>{{ optional($r->checked_in_at)->format('d M H:i') }}</td>
<td>@if ($left < 0)<span class="badge b-cancelled">Overdue by {{ intdiv(abs($left), 60) }}h {{ abs($left) % 60 }}m</span>
    @else<span class="badge {{ $left < 360 ? 'b-pending' : 'b-confirmed' }}">{{ intdiv($left, 60) }}h {{ $left % 60 }}m left</span>@endif</td>
<td style="white-space:nowrap"><a class="btn sm ghost" target="_blank" href="{{ route('admin.formc.sheet', $r) }}">Print sheet</a>
<form method="post" action="{{ route('admin.formc.filed', $r) }}" style="display:inline-flex;gap:4px">@csrf<input name="reference" placeholder="Portal ref" style="width:120px"><button class="btn sm" type="submit">Mark filed</button></form></td></tr>
@empty<tr><td colspan="5" class="muted center">Nothing pending.</td></tr>@endforelse
</tbody></table></div>
<h3 style="margin-top:20px">Recently filed</h3>
<div class="tablewrap"><table><thead><tr><th>Guest</th><th>Room</th><th>Filed</th><th>Reference</th></tr></thead><tbody>
@forelse ($filed as $r)<tr><td>{{ $r->guest?->name }}</td><td>{{ $r->room?->number }}</td><td>{{ optional($r->form_c_filed_at)->format('d M H:i') }}</td><td>{{ $r->form_c_reference }}</td></tr>
@empty<tr><td colspan="4" class="muted center">None yet.</td></tr>@endforelse</tbody></table></div>
@endsection
