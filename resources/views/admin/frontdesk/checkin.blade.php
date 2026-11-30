@extends('layouts.admin')
@section('title', 'Check in '.$r->reference)
@section('content')
@php $g = $r->guest; $foreign = old('is_foreign', $g?->is_foreign); @endphp
<div class="topbar"><h1>Check in: {{ $r->reference }}</h1><a class="btn ghost" href="{{ route('admin.reservations.show', $r) }}">Back</a></div>
@if ($g?->blacklisted)<div class="flash err"><b>Do-not-accept list:</b> {{ $g->blacklist_reason ?: 'no reason noted' }}
    @if (auth()->user()->hasRole('manager'))<label style="font-weight:400"><input type="checkbox" form="cif" name="allow_blacklisted" value="1"> Manager override: allow this guest</label>@endif</div>@endif
<form id="cif" method="post" enctype="multipart/form-data" action="{{ route('admin.checkin.store', $r) }}">@csrf
<div class="grid g2" style="align-items:start">
<div class="card">
    <h3>Stay</h3>
    <p>{{ $r->roomType->name }} &middot; {{ $r->check_in->format('D d M') }} &rarr; {{ $r->check_out->format('D d M Y') }} ({{ $r->nights() }} nights)<br>
    Paid {{ \App\Support\Money::inr($r->paid()) }} of {{ \App\Support\Money::inr($r->total_amount) }}</p>
    @if ($r->check_in->gt(today()))<label style="font-weight:600"><input type="checkbox" name="early" value="1" @checked(old('early'))> Early arrival (booked from {{ $r->check_in->format('d M') }}, starts today)</label>@endif
    <div class="field"><label>Assign room *</label><select name="room_id" required>
        <option value="">Choose a free room</option>
        @foreach ($rooms as $rm)<option value="{{ $rm->id }}" @selected(old('room_id', $r->room_id) == $rm->id)>{{ $rm->number }} - {{ $rm->status }}@if($rm->status==='dirty') (needs cleaning)@endif</option>@endforeach
    </select>@if ($rooms->isEmpty())<div class="small" style="color:#c0392b">No free room of this type. Use the room chart to free one, or change the room type.</div>@endif</div>
    <h3>Guest</h3>
    <div class="grid g2">
        <div class="field"><label>Full name *</label><input name="name" value="{{ old('name', $g?->name) }}" required></div>
        <div class="field"><label>Phone</label><input name="phone" value="{{ old('phone', $g?->phone) }}"></div>
        <div class="field"><label>Email</label><input name="email" value="{{ old('email', $g?->email) }}"></div>
        <div class="field"><label>City</label><input name="city" value="{{ old('city', $g?->city) }}"></div>
    </div>
    <div class="field"><label>Address</label><input name="address" value="{{ old('address', $g?->address) }}"></div>
    <label style="font-weight:700"><input type="checkbox" name="is_foreign" id="isForeign" value="1" @checked($foreign)> Foreign national (Form C needed)</label>
    <div class="field"><label>Nationality</label><input name="nationality" value="{{ old('nationality', $g?->nationality ?? 'Indian') }}"></div>
</div>
<div class="card">
    <h3>Identity</h3>
    <div class="grid g2">
        <div class="field"><label>ID type @if(!$foreign)*@endif</label><select name="id_type">
            <option value="">-</option>@foreach (['aadhaar'=>'Aadhaar','passport'=>'Passport','voter'=>'Voter ID','driving'=>'Driving licence','pan'=>'PAN'] as $k=>$l)<option value="{{ $k }}" @selected(old('id_type', $g?->id_type)===$k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label>ID number</label><input name="id_number" value="{{ old('id_number', $g?->id_number) }}"></div>
        <div class="field"><label>ID photo / scan</label><input type="file" name="id_photo" accept="image/*,application/pdf" capture="environment"></div>
        <div class="field"><label>Guest photo</label><input type="file" name="guest_photo" accept="image/*" capture="user"></div>
    </div>
    <div id="foreignBox" style="display:{{ $foreign ? 'block' : 'none' }}">
        <h3>Foreign guest (Form C details)</h3>
        <div class="grid g2">
            <div class="field"><label>Passport number *</label><input name="passport_no" value="{{ old('passport_no', $g?->passport_no) }}"></div>
            <div class="field"><label>Passport expiry</label><input type="date" name="passport_expiry" value="{{ old('passport_expiry', optional($g?->passport_expiry)->toDateString()) }}"></div>
            <div class="field"><label>Date of birth *</label><input type="date" name="date_of_birth" value="{{ old('date_of_birth', optional($g?->date_of_birth)->toDateString()) }}"></div>
            <div class="field"><label>Visa number *</label><input name="visa_no" value="{{ old('visa_no', $g?->visa_no) }}"></div>
            <div class="field"><label>Visa type</label><input name="visa_type" placeholder="Tourist, Business, e-Visa..." value="{{ old('visa_type', $g?->visa_type) }}"></div>
            <div class="field"><label>Visa expiry *</label><input type="date" name="visa_expiry" value="{{ old('visa_expiry', optional($g?->visa_expiry)->toDateString()) }}"></div>
            <div class="field"><label>Arrived in India on *</label><input type="date" name="arrived_india_on" value="{{ old('arrived_india_on', optional($g?->arrived_india_on)->toDateString()) }}"></div>
            <div class="field"><label>Coming from *</label><input name="arrived_from" value="{{ old('arrived_from', $g?->arrived_from) }}"></div>
            <div class="field"><label>Next destination</label><input name="next_destination" value="{{ old('next_destination', $g?->next_destination) }}"></div>
            <div class="field"><label>Purpose of visit</label><input name="purpose_of_visit" value="{{ old('purpose_of_visit', $g?->purpose_of_visit ?? 'Tourism') }}"></div>
            <div class="field"><label>Visa / passport scan</label><input type="file" name="visa_photo" accept="image/*,application/pdf" capture="environment"></div>
        </div>
    </div>
</div>
</div>
<div class="card" style="margin-top:14px"><h3>Other guests in the room</h3>
    <div id="comp">
        @foreach ($r->stayGuests as $sg)<div class="small muted">Already added: {{ $sg->guest?->name }}</div>@endforeach
    </div>
    <button type="button" class="btn sm ghost" id="addComp">+ Add a guest</button>
</div>
<p><button class="btn alt" type="submit" @disabled($rooms->isEmpty())>Check in</button></p>
</form>
@push('scripts')
<script>
(function(){
  var fb=document.getElementById('foreignBox'),cb=document.getElementById('isForeign');
  cb.addEventListener('change',function(){fb.style.display=cb.checked?'block':'none';});
  var n=0,box=document.getElementById('comp');
  document.getElementById('addComp').addEventListener('click',function(){
    var i=n++,d=document.createElement('div');d.className='kcard';
    d.innerHTML='<div class="grid g4"><div class="field"><label>Name</label><input name="companions['+i+'][name]"></div>'+
      '<div class="field"><label>ID type</label><select name="companions['+i+'][id_type]"><option value="">-</option><option value="aadhaar">Aadhaar</option><option value="passport">Passport</option><option value="voter">Voter ID</option><option value="driving">Driving licence</option></select></div>'+
      '<div class="field"><label>ID / passport no.</label><input name="companions['+i+'][id_number]"></div>'+
      '<div class="field"><label>Foreign national?</label><select name="companions['+i+'][is_foreign]"><option value="0">No</option><option value="1">Yes</option></select></div></div>'+
      '<div class="grid g4"><div class="field"><label>Nationality</label><input name="companions['+i+'][nationality]"></div><div class="field"><label>Visa no.</label><input name="companions['+i+'][visa_no]"></div>'+
      '<div class="field"><label>Visa expiry</label><input type="date" name="companions['+i+'][visa_expiry]"></div><div class="field"><label>Date of birth</label><input type="date" name="companions['+i+'][date_of_birth]"></div></div>';
    box.appendChild(d);
  });
})();
</script>
@endpush
@endsection
