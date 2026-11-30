@extends('layouts.admin')
@section('title', 'Messages')
@section('content')
<div class="topbar"><h1>Messages</h1><a class="btn ghost" href="{{ route('admin.resource.index', 'message-templates') }}">Edit templates</a></div>
<div class="card" style="margin-bottom:14px">
    <b>Delivery status</b><br>
    Email: <span class="badge {{ in_array($mailer, ['log','array']) ? 'b-pending' : 'b-confirmed' }}">{{ in_array($mailer, ['log','array']) ? 'Not connected (messages are logged only)' : 'Connected ('.$mailer.')' }}</span>
    &nbsp; WhatsApp: <span class="badge {{ $whatsappLive ? 'b-confirmed' : 'b-pending' }}">{{ $whatsappLive ? 'Cloud API connected' : 'Logged only - use the one-click WhatsApp button on a booking' }}</span>
</div>
<form class="toolbar" method="get">
    <div class="field"><label>Channel</label><select name="channel"><option value="">All</option><option value="email" @selected(request('channel')==='email')>Email</option><option value="whatsapp" @selected(request('channel')==='whatsapp')>WhatsApp</option></select></div>
    <div class="field"><label>Status</label><select name="status"><option value="">All</option>@foreach(['sent','logged','failed','queued'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ $s }}</option>@endforeach</select></div>
    <button class="btn ghost" type="submit">Filter</button>
</form>
<div class="tablewrap"><table>
<thead><tr><th>When</th><th>Channel</th><th>To</th><th>Template</th><th>Message</th><th>Status</th></tr></thead><tbody>
@forelse ($rows as $m)
<tr><td>{{ $m->created_at->format('d M H:i') }}</td><td>{{ $m->channel }}</td><td>{{ $m->to }}</td><td>{{ $m->template }}@if($m->reservation)<br><a class="small" href="{{ route('admin.reservations.show', $m->reservation) }}">{{ $m->reservation->reference }}</a>@endif</td>
<td style="max-width:420px"><b>{{ $m->subject }}</b><div class="small muted" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($m->body, 220) }}</div></td>
<td><span class="badge b-{{ $m->status === 'failed' ? 'cancelled' : ($m->status === 'sent' ? 'confirmed' : 'pending') }}">{{ $m->status }}</span>@if($m->error)<div class="small">{{ $m->error }}</div>@endif</td></tr>
@empty<tr><td colspan="6" class="muted center">No messages yet.</td></tr>@endforelse
</tbody></table></div>
{{ $rows->links() }}
@endsection
