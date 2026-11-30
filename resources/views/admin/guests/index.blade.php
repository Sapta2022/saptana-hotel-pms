@extends('layouts.admin')
@section('title', 'Guests')
@section('content')
<div class="topbar"><h1>Guests</h1><a class="btn ghost" href="{{ route('admin.export.guests') }}">Export CSV</a></div>
<form class="toolbar" method="get">
    <div class="field"><label>Search</label><input name="q" value="{{ request('q') }}" placeholder="Name, phone, email, ID"></div>
    <label style="font-weight:400"><input type="checkbox" name="vip" value="1" @checked(request('vip'))> VIP</label>
    <label style="font-weight:400"><input type="checkbox" name="foreign" value="1" @checked(request('foreign'))> Foreign</label>
    <label style="font-weight:400"><input type="checkbox" name="blacklisted" value="1" @checked(request('blacklisted'))> Do-not-accept</label>
    <button class="btn ghost" type="submit">Filter</button>
</form>
<div class="tablewrap"><table>
<thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Nationality</th><th class="num">Bookings</th><th></th></tr></thead><tbody>
@forelse ($rows as $g)
<tr><td><a href="{{ route('admin.guests.show', $g) }}"><b>{{ $g->name }}</b></a></td><td>{{ $g->phone }}</td><td>{{ $g->email }}</td><td>{{ $g->nationality }}</td><td class="num">{{ $g->reservations_count }}</td>
<td>@if($g->vip)<span class="badge b-confirmed">VIP</span> @endif @if($g->is_foreign)<span class="badge b-checked_in">Foreign</span> @endif @if($g->blacklisted)<span class="badge b-cancelled">Do not accept</span>@endif</td></tr>
@empty<tr><td colspan="6" class="muted center">No guests found.</td></tr>@endforelse
</tbody></table></div>
{{ $rows->links() }}
@endsection
