@extends('layouts.admin')
@section('title', 'OTA & channels')
@section('content')
<div class="topbar"><h1>OTA & channels</h1></div>
<p class="muted">Two ways to connect MakeMyTrip, Booking.com, Airbnb and similar sites. <b>Calendar links (iCal)</b> work today and need no vendor, but carry dates only. A <b>channel manager</b> link sends live rooms-left and prices and receives full bookings; it needs a vendor account, so it runs in demo mode until you have one.</p>

<div class="card">
<h3>1. Calendar links (iCal)</h3>
<div class="tablewrap"><table>
<thead><tr><th>Channel</th><th>Room type</th><th>Your calendar link (give this to the channel)</th><th>Last sync</th><th></th></tr></thead><tbody>
@forelse ($feeds as $f)
<tr><td><b>{{ $f->channel_name }}</b>@if(! $f->active) <span class="muted">(paused)</span>@endif<br><span class="muted small">{{ $f->import_url ? 'Pulls: '.\Illuminate\Support\Str::limit($f->import_url, 40) : 'Export only' }}</span></td>
<td>{{ $f->roomType->name }}</td>
<td><input readonly value="{{ route('ical.export', $f->export_token) }}" onclick="this.select()" style="width:100%;font-size:12px"></td>
<td class="small">{{ $f->last_synced_at?->diffForHumans() ?? 'never' }}<br>{{ $f->last_status }}</td>
<td style="white-space:nowrap">
    <form method="post" action="{{ route('admin.channels.feeds.sync', $f) }}" style="display:inline">@csrf<button class="btn ghost" type="submit">Sync now</button></form>
    <form method="post" action="{{ route('admin.channels.feeds.toggle', $f) }}" style="display:inline">@csrf<button class="btn ghost" type="submit">{{ $f->active ? 'Pause' : 'Resume' }}</button></form>
    <form method="post" action="{{ route('admin.channels.feeds.destroy', $f) }}" style="display:inline" onsubmit="return confirm('Remove this calendar link?')">@csrf @method('DELETE')<button class="btn ghost" type="submit">Remove</button></form>
</td></tr>
@empty
<tr><td colspan="5" class="muted">No calendars yet.</td></tr>
@endforelse
</tbody></table></div>
@if ($feeds->count())<form method="post" action="{{ route('admin.channels.feeds.sync-all') }}" style="margin:8px 0">@csrf<button class="btn ghost" type="submit">Sync all calendars now</button> <span class="muted small">They also sync by themselves every 30 minutes.</span></form>@endif
<form method="post" action="{{ route('admin.channels.feeds.store') }}" class="grid g3" style="margin-top:10px">@csrf
    <div class="field"><label>Channel name</label><input name="channel_name" placeholder="Airbnb" required></div>
    <div class="field"><label>Room type</label><select name="room_type_id">@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
    <div class="field"><label>Their calendar link (to pull their bookings)</label><input type="url" name="import_url" placeholder="https://..."></div>
    <div><button class="btn" type="submit">Add calendar</button></div>
</form>
<p class="muted small">A calendar is per room type, so this suits types with one or a few rooms. Each booking on the channel's calendar takes one room. The channel shares dates only, not guest names or prices. The link we give the channel lists only the nights when that room type is sold out.</p>
</div>

<div class="card">
<h3>2. Channel manager link</h3>
<form method="post" action="{{ route('admin.channels.save') }}" class="grid g3">@csrf
    <div class="field"><label>Provider</label><select name="provider">@foreach (\App\Services\ChannelManager::PROVIDERS as $k => $v)<option value="{{ $k }}" @selected(($c->provider ?? 'demo') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="field"><label>Status</label><select name="status">@foreach (['not_connected'=>'Off','demo'=>'Demo (log only)','live'=>'Live'] as $k=>$v)<option value="{{ $k }}" @selected(($c->status ?? 'not_connected') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="field"><label>Property ID at the provider</label><input name="property_id" value="{{ $c->property_id ?? '' }}"></div>
    <div class="field"><label>Endpoint address (custom HTTP only)</label><input type="url" name="endpoint" value="{{ $k['endpoint'] ?? '' }}"></div>
    <div class="field"><label>API key {{ ! empty($k['api_key']) ? '(saved, leave blank to keep)' : '' }}</label><input type="password" name="api_key" autocomplete="off"></div>
    <div class="field"><label style="font-weight:400"><input type="checkbox" name="auto_push" value="1" @checked($c?->auto_push ?? true)> Send changes as soon as a booking is made or cancelled</label></div>
    <div><button class="btn" type="submit">Save</button></div>
</form>
@if ($c)
<p class="small">Bookings from the channel arrive at this address (POST, JSON): <input readonly value="{{ route('webhooks.channel', $c->webhook_token) }}" onclick="this.select()" style="width:100%;font-size:12px"></p>
@if (in_array($c->status, ['demo', 'live']))
<form method="post" action="{{ route('admin.channels.push') }}">@csrf<button class="btn ghost" type="submit">Send rooms and rates now (next 90 days)</button> <span class="muted small">Last sent: {{ $c->last_push_at?->diffForHumans() ?? 'never' }}</span></form>
@endif
@endif
<p class="muted small">Room codes: give each room type the code your channel manager uses (Hotel setup, Room types, "Channel code"). Without one the room type's short name is used.</p>
</div>

@if ($c && in_array($c->status, ['demo', 'live']))
<div class="card">
<h3>Try it: pretend the channel sent a booking</h3>
<form method="post" action="{{ route('admin.channels.simulate') }}" class="grid g3">@csrf
    <div class="field"><label>Channel</label><input name="channel" value="MakeMyTrip" required></div>
    <div class="field"><label>Message</label><select name="action"><option value="new">New booking</option><option value="modified">Dates changed</option><option value="cancelled">Cancelled</option></select></div>
    <div class="field"><label>Their booking reference</label><input name="reference" value="MMT{{ rand(100000, 999999) }}" required></div>
    <div class="field"><label>Room type</label><select name="room_type_id">@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
    <div class="field"><label>Check-in</label><input type="date" name="check_in" value="{{ today()->addDays(3)->toDateString() }}"></div>
    <div class="field"><label>Check-out</label><input type="date" name="check_out" value="{{ today()->addDays(5)->toDateString() }}"></div>
    <div class="field"><label>Guest name</label><input name="guest_name" value="Rohit Das"></div>
    <div class="field"><label>Amount they show (kept in the notes)</label><input type="number" name="amount" value="5400"></div>
    <div><button class="btn" type="submit">Send</button></div>
</form></div>
@endif

<h3>Sync log</h3>
<div class="tablewrap"><table>
<thead><tr><th>When</th><th>Direction</th><th>What</th><th>Result</th><th>Detail</th></tr></thead><tbody>
@forelse ($logs as $l)
<tr><td class="small">{{ $l->created_at->format('d M H:i') }}</td><td>{{ $l->direction === 'push' ? 'Sent' : 'Received' }}</td><td>{{ str_replace('_', ' ', $l->action) }}</td>
<td><span class="badge {{ $l->status === 'ok' ? 'b-confirmed' : ($l->status === 'failed' ? 'b-cancelled' : 'b-pending') }}">{{ $l->status }}</span></td><td class="small">{{ $l->detail }}</td></tr>
@empty
<tr><td colspan="5" class="muted">Nothing yet.</td></tr>
@endforelse
</tbody></table></div>
@endsection
