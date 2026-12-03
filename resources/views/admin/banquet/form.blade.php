@extends('layouts.admin')
@section('title', $e->exists ? 'Edit '.$e->number : 'New banquet booking')
@section('content')
@php $locked = $e->exists && $e->invoice_no; @endphp
<div class="topbar"><h1>{{ $e->exists ? 'Edit '.$e->number : 'New enquiry / booking' }}</h1><a class="btn ghost" href="{{ $e->exists ? route('admin.banquet.show', $e) : route('admin.banquet.index') }}">Back</a></div>
@if ($locked)<div class="flash err">Invoice {{ $e->invoice_no }} is already issued, so the prices are frozen. You can still change the client, notes and timings.</div>@endif
<form method="post" action="{{ $e->exists ? route('admin.banquet.update', $e) : route('admin.banquet.store') }}">@csrf @if($e->exists) @method('PUT') @endif
<div class="grid g2" style="align-items:start">
<div class="card"><h3>Client</h3>
    <div class="field"><label>Client name *</label><input name="client_name" value="{{ old('client_name', $e->client_name) }}" required></div>
    <div class="grid g2"><div class="field"><label>Phone</label><input name="client_phone" value="{{ old('client_phone', $e->client_phone) }}"></div>
    <div class="field"><label>Email</label><input type="email" name="client_email" value="{{ old('client_email', $e->client_email) }}"></div></div>
    <div class="grid g2"><div class="field"><label>GSTIN (if company)</label><input name="client_gstin" value="{{ old('client_gstin', $e->client_gstin) }}"></div>
    <div class="field"><label>Address</label><input name="client_address" value="{{ old('client_address', $e->client_address) }}"></div></div>
    <div class="field"><label>Notes</label><textarea name="notes">{{ old('notes', $e->notes) }}</textarea></div>
</div>
<div class="card"><h3>Event</h3>
    <div class="grid g2"><div class="field"><label>Type</label><select name="type">@foreach (config('hotel.banquet_types') as $k => $v)<option value="{{ $k }}" @selected(old('type', $e->type) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="field"><label>Hall</label><select name="hall_id"><option value="">- not decided -</option>@foreach ($halls as $h)<option value="{{ $h->id }}" @selected(old('hall_id', $e->hall_id) == $h->id)>{{ $h->name }} ({{ $h->capacity }} seats)</option>@endforeach</select></div></div>
    <div class="grid g3"><div class="field"><label>Date *</label><input type="date" name="event_date" value="{{ old('event_date', $e->event_date?->toDateString() ?? $e->event_date) }}" required></div>
    <div class="field"><label>From *</label><input type="time" name="start_time" value="{{ old('start_time', $e->start_time) }}" required></div>
    <div class="field"><label>To *</label><input type="time" name="end_time" value="{{ old('end_time', $e->end_time) }}" required></div></div>
    <div class="grid g2"><div class="field"><label>Guests</label><input type="number" min="0" name="guests" value="{{ old('guests', $e->guests ?? 100) }}" required></div>
    <div class="field"><label>Per-plate rate (food)</label><input type="number" step="0.01" min="0" name="plate_rate" value="{{ old('plate_rate', $e->plate_rate ?? 0) }}" required @readonly($locked)></div></div>
    <div class="grid g3"><div class="field"><label>Hall rent</label><input type="number" step="0.01" min="0" name="hall_rent" value="{{ old('hall_rent', $e->hall_rent ?? 0) }}" required @readonly($locked)></div>
    <div class="field"><label>Hall GST %</label><input type="number" step="0.01" name="hall_gst" value="{{ old('hall_gst', $e->hall_gst ?? config('hotel.banquet_gst.hall')) }}" @readonly($locked)></div>
    <div class="field"><label>Food GST %</label><input type="number" step="0.01" name="food_gst" value="{{ old('food_gst', $e->food_gst ?? config('hotel.banquet_gst.food')) }}" @readonly($locked)></div></div>
</div></div>
<div class="card" style="margin-top:12px"><h3>Extras (decor, DJ, rooms, liquor, etc.)</h3>
<div class="tablewrap"><table><thead><tr><th>Description</th><th style="width:100px">Qty</th><th style="width:130px">Price each</th><th style="width:90px">GST %</th></tr></thead><tbody>
@for ($n = 0; $n < max(4, count($extra) + 2); $n++)
<tr><td><input name="extra[{{ $n }}][description]" value="{{ old('extra.'.$n.'.description', $extra[$n]['description'] ?? '') }}" @readonly($locked)></td>
<td><input type="number" step="0.01" min="0" name="extra[{{ $n }}][quantity]" value="{{ old('extra.'.$n.'.quantity', $extra[$n]['quantity'] ?? '') }}" @readonly($locked)></td>
<td><input type="number" step="0.01" min="0" name="extra[{{ $n }}][unit_price]" value="{{ old('extra.'.$n.'.unit_price', $extra[$n]['unit_price'] ?? '') }}" @readonly($locked)></td>
<td><input type="number" step="0.01" min="0" name="extra[{{ $n }}][gst_rate]" value="{{ old('extra.'.$n.'.gst_rate', $extra[$n]['gst_rate'] ?? 18) }}" @readonly($locked)></td></tr>
@endfor</tbody></table></div>
<button class="btn" type="submit" style="margin-top:12px">{{ $e->exists ? 'Save changes' : 'Save enquiry' }}</button></div>
</form>
@endsection
