@extends('layouts.admin')
@section('title', 'New spa booking')
@section('content')
<div class="topbar"><h1>New spa booking</h1><a class="btn ghost" href="{{ route('admin.spa.index') }}">Back</a></div>
@if ($treatments->isEmpty())<div class="flash err">Add treatments first. <a href="{{ route('admin.resource.create', 'spa-treatments') }}">Add treatment</a></div>@endif
<form method="post" action="{{ route('admin.spa.store') }}" class="card" style="max-width:720px">@csrf
    <div class="field"><label>Who is it for?</label>
        @foreach (\App\Services\SpaService::KINDS as $k => $v)<label style="font-weight:400;display:block"><input type="radio" name="kind" value="{{ $k }}" @checked(old('kind', 'guest') === $k)> {{ $v }}</label>@endforeach</div>
    <div class="field"><label>Room (in-house guest)</label><select name="room_id"><option value="">-</option>@foreach ($inHouse as $x)<option value="{{ $x->room_id }}" @selected(old('room_id') == $x->room_id)>Room {{ $x->room->number }} - {{ $x->guest?->name }}</option>@endforeach</select></div>
    <div class="grid g2"><div class="field"><label>Customer name (outside customer)</label><input name="customer_name" value="{{ old('customer_name') }}"></div>
    <div class="field"><label>Phone</label><input name="customer_phone" value="{{ old('customer_phone') }}"></div></div>
    <div class="grid g3"><div class="field"><label>Treatment *</label><select name="treatment_id" required>@foreach ($treatments as $t)<option value="{{ $t->id }}" @selected(old('treatment_id') == $t->id)>{{ $t->name }} - {{ $t->duration_min }} min - &#8377;{{ number_format($t->price, 0) }}</option>@endforeach</select></div>
    <div class="field"><label>Therapist</label><select name="therapist_id"><option value="">-</option>@foreach ($therapists as $t)<option value="{{ $t->id }}" @selected(old('therapist_id') == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
    <div class="field"><label>Starts *</label><input type="datetime-local" name="starts_at" value="{{ old('starts_at', today()->setTime(16, 0)->format('Y-m-d\TH:i')) }}" required></div></div>
    <div class="field"><label>Notes</label><input name="notes" value="{{ old('notes') }}"></div>
    <button class="btn" type="submit">Book</button>
</form>
@endsection
