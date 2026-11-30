@extends('layouts.admin')
@section('title', $guest->name)
@section('content')
<div class="topbar"><h1>{{ $guest->name }} @if($guest->vip)<span class="badge b-confirmed">VIP</span>@endif @if($guest->blacklisted)<span class="badge b-cancelled">Do not accept</span>@endif</h1><a class="btn ghost" href="{{ route('admin.guests.index') }}">Back</a></div>
<div class="stats"><div class="stat"><b>{{ $stays->count() }}</b><span>Bookings</span></div><div class="stat"><b>{{ $guest->stays_count }}</b><span>Completed stays</span></div><div class="stat"><b>{{ \App\Support\Money::inr($spend) }}</b><span>Billed (stays)</span></div></div>
<div class="grid g2" style="align-items:start">
<form class="card" method="post" action="{{ route('admin.guests.update', $guest) }}">@csrf @method('PUT')
    <div class="grid g2">
        <div class="field"><label>Name</label><input name="name" value="{{ $guest->name }}" required></div>
        <div class="field"><label>Phone</label><input name="phone" value="{{ $guest->phone }}"></div>
        <div class="field"><label>Email</label><input name="email" value="{{ $guest->email }}"></div>
        <div class="field"><label>City</label><input name="city" value="{{ $guest->city }}"></div>
        <div class="field"><label>Nationality</label><input name="nationality" value="{{ $guest->nationality }}"></div>
        <div class="field"><label>ID type</label><input name="id_type" value="{{ $guest->id_type }}"></div>
        <div class="field"><label>ID number</label><input name="id_number" value="{{ $guest->id_number }}"></div>
        <div class="field"><label>Passport no.</label><input name="passport_no" value="{{ $guest->passport_no }}"></div>
        <div class="field"><label>Visa no.</label><input name="visa_no" value="{{ $guest->visa_no }}"></div>
        <div class="field"><label>Visa expiry</label><input type="date" name="visa_expiry" value="{{ optional($guest->visa_expiry)->toDateString() }}"></div>
    </div>
    <div class="field"><label>Address</label><input name="address" value="{{ $guest->address }}"></div>
    <div class="field"><label>Notes (preferences, allergies, complaints)</label><textarea name="notes">{{ $guest->notes }}</textarea></div>
    <label style="font-weight:400"><input type="checkbox" name="is_foreign" value="1" @checked($guest->is_foreign)> Foreign national</label>
    <label style="font-weight:400"><input type="checkbox" name="vip" value="1" @checked($guest->vip)> VIP</label>
    <label style="font-weight:400"><input type="checkbox" name="blacklisted" value="1" @checked($guest->blacklisted)> Do not accept</label>
    <div class="field"><label>Reason (if do-not-accept)</label><input name="blacklist_reason" value="{{ $guest->blacklist_reason }}"></div>
    <button class="btn" type="submit">Save</button>
    <div class="small" style="margin-top:8px">Scans:
        @foreach (['id' => $guest->id_photo_path, 'visa' => $guest->visa_photo_path, 'photo' => $guest->guest_photo_path] as $t => $p)@if($p)<a href="{{ route('admin.guests.file', [$guest, $t]) }}" target="_blank">{{ $t }}</a> @endif @endforeach
        @unless($guest->id_photo_path || $guest->visa_photo_path || $guest->guest_photo_path)<span class="muted">none uploaded</span>@endunless</div>
</form>
<div class="card"><h3>Stay history</h3>
    @forelse ($stays as $s)<div class="kcard"><a href="{{ route('admin.reservations.show', $s) }}"><b>{{ $s->reference }}</b></a> <span class="badge b-{{ $s->status }}">{{ str_replace('_',' ',$s->status) }}</span><br><span class="small muted">{{ $s->check_in->format('d M Y') }} to {{ $s->check_out->format('d M Y') }} &middot; {{ $s->roomType?->name }} @if($s->room)#{{ $s->room->number }}@endif &middot; {{ \App\Support\Money::inr($s->total_amount) }}</span></div>
    @empty<p class="muted">No bookings.</p>@endforelse
    <form method="post" action="{{ route('admin.guests.merge', $guest) }}" data-confirm="Merge this guest into the other and delete this record?" style="margin-top:14px">@csrf
        <div class="toolbar"><div class="field"><label>Duplicate? Merge into guest ID</label><input type="number" name="into" style="width:110px" placeholder="ID"></div><button class="btn sm ghost" type="submit">Merge</button></div>
        <div class="small muted">This guest's ID is {{ $guest->id }}.</div></form>
</div>
</div>
@endsection
