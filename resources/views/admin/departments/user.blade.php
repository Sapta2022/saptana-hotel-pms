@extends('layouts.admin')
@section('title', $u->name)
@section('content')
<div class="topbar"><h1>{{ $u->name }}</h1><a class="btn ghost" href="{{ route('admin.departments.index') }}">Back</a></div>
<div class="card" style="max-width:760px">
<form method="post" action="{{ route('admin.departments.user.save', $u->id) }}">@csrf @method('PUT')
<div class="grid g2">
    <div class="field"><label>Name *</label><input name="name" value="{{ old('name', $u->name) }}" required></div>
    <div class="field"><label>Login email *</label><input type="email" name="email" value="{{ old('email', $u->email) }}" required></div>
    <div class="field"><label>Phone</label><input name="phone" value="{{ old('phone', $u->phone) }}"></div>
    <div class="field"><label>Title</label><input name="designation" value="{{ old('designation', $u->designation) }}"></div>
    <div class="field"><label>Department *</label><select name="department_id">@foreach ($depts as $d)<option value="{{ $d->id }}" @selected(old('department_id', $u->department_id) == $d->id)>{{ $d->name }}</option>@endforeach</select>
        <span class="muted small">Moving a person changes what they can open.</span></div>
    <div class="field"><label>New password (blank = keep)</label><input name="password" minlength="8"></div>
</div>
<div class="field"><label style="font-weight:400"><input type="checkbox" name="active" value="1" @checked(old('active', $u->active))> Can sign in</label></div>
@if (auth()->user()->hasRole('manager', 'hr'))<div class="field"><label style="font-weight:400"><input type="checkbox" name="is_head" value="1" @checked($u->is_head)> Department head (can add and edit this department's users)</label></div>@endif
@if ($hotels->count() > 1)
<div class="field"><label>Also allowed to open these hotels</label>
    @foreach ($hotels as $h)@if ($h->id !== $u->hotel_id)<label style="font-weight:400;display:inline-block;margin-right:14px"><input type="checkbox" name="hotel_ids[]" value="{{ $h->id }}" @checked(in_array($h->id, $mine))> {{ $h->name }}</label>@endif @endforeach
    <div class="muted small">Home hotel: {{ $u->hotel?->name }}. Use this for a group manager or accountant who covers several hotels.</div></div>
@endif
<button class="btn" type="submit">Save</button>
</form></div>
@endsection
