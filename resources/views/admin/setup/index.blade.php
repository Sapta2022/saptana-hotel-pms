@extends('layouts.admin')
@section('title', 'Hotel setup')
@section('content')
<h1>Hotel setup</h1>
<div class="grid g4" style="margin-bottom:16px">
    @foreach (['room-types' => 'Room types', 'rooms' => 'Rooms', 'users' => 'Staff logins'] as $k => $l)
        @if (\App\Support\Access::allows(auth()->user(), \App\Support\Resources::get($k)['module']))
        <a class="card" href="{{ route('admin.resource.index', $k) }}" style="text-decoration:none"><b>{{ $l }}</b><br><span class="muted small">Manage</span></a>
        @endif
    @endforeach
    @if (Route::has('admin.activity'))<a class="card" href="{{ route('admin.activity') }}" style="text-decoration:none"><b>Activity log</b><br><span class="muted small">Who did what</span></a>@endif
</div>
<form class="card" method="post" action="{{ route('admin.setup.update') }}" style="max-width:860px">@csrf @method('PUT')
    <h3>Hotel profile (shown on the website and invoices)</h3>
    <div class="grid g2">
        <div class="field"><label>Hotel name *</label><input name="name" value="{{ old('name', $hotel->name) }}" required></div>
        <div class="field"><label>Tagline</label><input name="tagline" value="{{ old('tagline', $hotel->tagline) }}"></div>
        <div class="field"><label>Address</label><input name="address" value="{{ old('address', $hotel->address) }}"></div>
        <div class="field"><label>City</label><input name="city" value="{{ old('city', $hotel->city) }}"></div>
        <div class="field"><label>State</label><input name="state" value="{{ old('state', $hotel->state) }}"></div>
        <div class="field"><label>GSTIN</label><input name="gstin" value="{{ old('gstin', $hotel->gstin) }}"></div>
        <div class="field"><label>Phone</label><input name="phone" value="{{ old('phone', $hotel->phone) }}"></div>
        <div class="field"><label>WhatsApp</label><input name="whatsapp" value="{{ old('whatsapp', $hotel->whatsapp) }}"></div>
        <div class="field"><label>Email</label><input name="email" value="{{ old('email', $hotel->email) }}"></div>
        <div class="field"><label>Check-in time</label><input name="checkin_time" value="{{ old('checkin_time', $hotel->checkin_time) }}"></div>
        <div class="field"><label>Check-out time</label><input name="checkout_time" value="{{ old('checkout_time', $hotel->checkout_time) }}"></div>
        <div class="field"><label>Free cancellation (days before arrival)</label><input type="number" name="free_cancel_days" value="{{ old('free_cancel_days', $hotel->free_cancel_days) }}"></div>
        <div class="field"><label>Advance payment % (online)</label><input type="number" name="advance_percent" value="{{ old('advance_percent', $hotel->advance_percent) }}"></div>
    </div>
    <div class="field"><label>About the hotel</label><textarea name="about">{{ old('about', $hotel->about) }}</textarea></div>
    <div class="field"><label>Cancellation policy</label><textarea name="cancellation_policy">{{ old('cancellation_policy', $hotel->cancellation_policy) }}</textarea></div>
    <button class="btn" type="submit">Save</button>
</form>
@endsection
