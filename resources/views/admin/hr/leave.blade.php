@extends('layouts.admin')
@section('title', 'Leave')
@section('content')
<div class="topbar"><h1>Leave</h1></div>
@include('admin.hr._nav')
<h3>Waiting for a decision</h3>
@forelse($pending as $l)
@php $bal = \App\Services\LeaveService::balance($l->user, $l->from_date->year)[$l->type] ?? null; @endphp
<div class="kcard"><b>{{ $l->user->name }}</b> &middot; {{ \App\Services\LeaveService::TYPES[$l->type] }} &middot; {{ $l->from_date->format('d M') }} to {{ $l->to_date->format('d M') }} ({{ \App\Services\LeaveService::days($l) }} day(s))
    @if($bal)<span class="muted small">&middot; {{ $bal['left'] }} of {{ $bal['allowed'] }} left this year</span>@endif
    @if($l->reason)<div class="small muted">{{ $l->reason }}</div>@endif
    <form method="post" action="{{ route('admin.hr.leave.decide', $l) }}" class="toolbar" style="margin-top:6px">@csrf
        <button class="btn sm alt" name="decision" value="approved" type="submit">Approve</button>
        <label style="font-weight:400"><input type="checkbox" name="as_unpaid" value="1"> as unpaid</label>
        <button class="btn sm danger" name="decision" value="rejected" type="submit">Reject</button></form></div>
@empty<p class="muted">No requests waiting.</p>@endforelse
<h3 style="margin-top:18px">Leave balance this year</h3>
<div class="tablewrap"><table><thead><tr><th>Staff</th>@foreach(config('hotel.leave_allowance') as $t => $a)<th class="num">{{ ucfirst($t) }} left (of {{ $a }})</th>@endforeach</tr></thead><tbody>
@foreach($staff as $u)@php $b = \App\Services\LeaveService::balance($u); @endphp<tr><td>{{ $u->name }}</td>@foreach($b as $x)<td class="num">{{ $x['left'] }}</td>@endforeach</tr>@endforeach</tbody></table></div>
<h3 style="margin-top:18px">Recent decisions</h3>
<div class="tablewrap"><table><thead><tr><th>Staff</th><th>Type</th><th>Dates</th><th>Status</th></tr></thead><tbody>
@forelse($recent as $l)<tr><td>{{ $l->user?->name }}</td><td>{{ $l->type }}</td><td>{{ $l->from_date->format('d M') }} - {{ $l->to_date->format('d M Y') }}</td><td><span class="badge b-{{ $l->status }}">{{ $l->status }}</span></td></tr>
@empty<tr><td colspan="4" class="muted center">None yet.</td></tr>@endforelse</tbody></table></div>
@endsection
