@extends('layouts.public')
@section('title', 'Contact - '.$currentHotel->name)
@section('content')
<div class="wrap" style="padding-top:24px;max-width:700px">
    <h1>Contact us</h1>
    <div class="card">
        <p><b>{{ $currentHotel->name }}</b><br>{{ $currentHotel->address }}, {{ $currentHotel->city }} {{ $currentHotel->state }}</p>
        <p>Phone: <a href="tel:{{ $currentHotel->phone }}">{{ $currentHotel->phone }}</a><br>
        @if($currentHotel->whatsapp)WhatsApp: <a href="https://wa.me/{{ preg_replace('/\D/','',$currentHotel->whatsapp) }}">{{ $currentHotel->whatsapp }}</a><br>@endif
        Email: <a href="mailto:{{ $currentHotel->email }}">{{ $currentHotel->email }}</a></p>
        <p class="muted small">Check-in from {{ $currentHotel->checkin_time }}, check-out by {{ $currentHotel->checkout_time }}.</p>
        @if($currentHotel->cancellation_policy)<h3>Cancellation policy</h3><p>{{ $currentHotel->cancellation_policy }}</p>@endif
    </div>
</div>
@endsection
