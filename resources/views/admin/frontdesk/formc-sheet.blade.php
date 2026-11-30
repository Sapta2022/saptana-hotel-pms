@extends('layouts.admin')
@section('title', 'Form C sheet '.$r->reference)
@section('content')
@php $h = $currentHotel; @endphp
<div class="topbar no-print"><h1>Form C sheet</h1><button class="btn" onclick="window.print()">Print</button></div>
@foreach ($people as $p)
<div class="card" style="margin-bottom:16px;page-break-after:always">
    <h2>Form C details: {{ $p->name }}</h2>
    <p class="muted small">For filing with the Foreigners Registration authority. Hotel: {{ $h->name }}, {{ $h->address }}, {{ $h->city }}. Booking {{ $r->reference }}.</p>
    <table>
    @foreach ([
        'Full name' => $p->name, 'Nationality' => $p->nationality, 'Date of birth' => optional($p->date_of_birth)->format('d M Y'),
        'Passport number' => $p->passport_no, 'Passport expiry' => optional($p->passport_expiry)->format('d M Y'),
        'Visa number' => $p->visa_no, 'Visa type' => $p->visa_type, 'Visa expiry' => optional($p->visa_expiry)->format('d M Y'),
        'Arrived in India on' => optional($p->arrived_india_on)->format('d M Y'), 'Coming from' => $p->arrived_from,
        'Arrived at this hotel' => optional($r->checked_in_at)->format('d M Y H:i'), 'Intended stay until' => $r->check_out->format('d M Y'),
        'Room' => $r->room?->number, 'Purpose of visit' => $p->purpose_of_visit, 'Next destination' => $p->next_destination,
        'Phone / email' => trim($p->phone.' '.$p->email),
    ] as $k => $v)<tr><th style="width:36%;text-transform:none">{{ $k }}</th><td>{{ $v ?: '-' }}</td></tr>@endforeach
    </table>
    <p class="small muted">Filing deadline: {{ optional($r->form_c_due_at)->format('d M Y H:i') }}. Attach the passport, visa and a recent photo when filing.
    @if ($p->id_photo_path || $p->visa_photo_path)Scans on file: <a href="{{ route('admin.guests.file', [$p, 'id']) }}">passport/ID</a> @if($p->visa_photo_path)<a href="{{ route('admin.guests.file', [$p, 'visa']) }}">visa</a>@endif @endif</p>
</div>
@endforeach
@if ($people->isEmpty())<p class="muted">No foreign guests on this booking.</p>@endif
@endsection
