@extends('layouts.admin')
@section('title', $b->name)
@section('content')
<div class="topbar"><h1>{{ $b->name }}</h1><a class="btn ghost" href="{{ route('admin.groups.index') }}">All groups</a></div>
<div class="stats">
    <div class="stat"><b>{{ $b->rooms }}</b><span>Rooms held ({{ $b->roomType->name }})</span></div>
    <div class="stat"><b>{{ $picked }}</b><span>Taken by guests</span></div>
    <div class="stat"><b>{{ max(0, $b->rooms - $picked) }}</b><span>Still open</span></div>
    <div class="stat"><b>{{ $b->release_date?->format('d M') ?? '-' }}</b><span>Release date</span></div>
</div>
<p>{{ $b->start_date->format('d M Y') }} to {{ $b->end_date->copy()->addDay()->format('d M Y') }} ({{ $b->start_date->diffInDays($b->end_date) + 1 }} night(s)),
 rate {{ $b->rate ? '₹'.number_format($b->rate).' per night' : 'normal' }}. Status: <b>{{ $b->status }}</b>. @if($b->notes)<br><span class="muted">{{ $b->notes }}</span>@endif</p>
@if ($b->status === 'held')
<div class="card">
<h3>Add a guest to the group</h3>
<form method="post" action="{{ route('admin.groups.book', $b) }}" class="grid g3">@csrf
    <div class="field"><label>Guest name *</label><input name="name" required></div>
    <div class="field"><label>Phone</label><input name="phone"></div>
    <div class="field"><label>Email</label><input type="email" name="email"></div>
    <div class="field"><label>Check-in</label><input type="date" name="check_in" value="{{ $b->start_date->toDateString() }}"></div>
    <div class="field"><label>Check-out</label><input type="date" name="check_out" value="{{ $b->end_date->copy()->addDay()->toDateString() }}"></div>
    <div class="field"><label>Adults</label><input type="number" name="adults" min="1" value="2"></div>
    <div><button class="btn" type="submit">Add to group</button></div>
</form>
<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">
    <form method="post" action="{{ route('admin.groups.release', $b) }}" onsubmit="return confirm('Put the unused rooms back on general sale?')">@csrf<button class="btn ghost" type="submit">Release unused rooms</button></form>
    <form method="post" action="{{ route('admin.groups.convert', $b) }}" onsubmit="return confirm('Make a named booking for every unused room?')">@csrf<button class="btn ghost" type="submit">Convert unused rooms to bookings</button></form>
    @if (! $rows->count())<form method="post" action="{{ route('admin.groups.destroy', $b) }}" onsubmit="return confirm('Delete this group?')">@csrf @method('DELETE')<button class="btn ghost" type="submit">Delete</button></form>@endif
</div></div>
@endif
<h3>Bookings in this group</h3>
<div class="tablewrap"><table>
<thead><tr><th>Reference</th><th>Guest</th><th>Dates</th><th>Room</th><th>Status</th><th>Total</th></tr></thead><tbody>
@forelse ($rows as $r)
<tr><td><a href="{{ route('admin.reservations.show', $r) }}">{{ $r->reference }}</a></td><td>{{ $r->guest?->name }}</td><td>{{ $r->check_in->format('d M') }} to {{ $r->check_out->format('d M') }}</td><td>{{ $r->room?->number ?? '-' }}</td><td>{{ $r->status }}</td><td>₹{{ number_format($r->total_amount) }}</td></tr>
@empty
<tr><td colspan="6" class="muted">Nobody added yet.</td></tr>
@endforelse
</tbody></table></div>
@endsection
