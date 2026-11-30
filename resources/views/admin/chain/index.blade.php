@extends('layouts.admin')
@section('title', 'Chain & SaaS')
@section('content')
<div class="topbar"><h1>All hotels</h1><div>
    <a class="btn ghost" href="{{ route('admin.resource.index', 'subscription-plans') }}">Plans</a>
    <a class="btn ghost" href="{{ route('admin.chain.invoices.csv') }}">Invoices (CSV)</a></div></div>
<div class="stats">
    <div class="stat"><b>{{ count($rows) }}</b><span>Hotels</span></div>
    <div class="stat"><b>{{ $totals['rooms'] }}</b><span>Rooms</span></div>
    <div class="stat"><b>{{ $totals['available'] ? round($totals['occupied'] / $totals['available'] * 100) : 0 }}%</b><span>Occupancy today</span></div>
    <div class="stat"><b>&#8377;{{ number_format($totals['today']) }}</b><span>Revenue today</span></div>
    <div class="stat"><b>&#8377;{{ number_format($totals['mtd']) }}</b><span>Revenue this month</span></div>
    <div class="stat"><b style="color:{{ $totals['due'] > 0 ? '#c0392b' : '#1b8a5a' }}">&#8377;{{ number_format($totals['due']) }}</b><span>Subscription due</span></div>
</div>
<div class="tablewrap"><table>
<thead><tr><th>Hotel</th><th>Rooms</th><th>In house</th><th>Occupancy</th><th>Arrivals</th><th>Departures</th><th>Revenue today</th><th>This month</th><th>Plan</th><th>Go-live</th><th></th></tr></thead><tbody>
@foreach ($rows as $r)
@php $h = $r['hotel']; $d = $r['day']; @endphp
<tr @if(! $h->active) style="opacity:.55" @endif>
<td><a href="{{ route('admin.chain.hotel', $h) }}"><b>{{ $h->name }}</b></a><br><span class="muted small">{{ $h->city }}{{ $h->active ? '' : ' - switched off' }}</span></td>
<td>{{ $r['rooms'] }}</td><td>{{ $d['in_house'] }}</td><td>{{ $d['occupancy'] }}%</td><td>{{ $d['arrivals'] }} <span class="muted small">+{{ $r['arriving'] }} due</span></td><td>{{ $d['departures'] }}</td>
<td>&#8377;{{ number_format($d['total_revenue']) }}</td><td>&#8377;{{ number_format($r['mtd']) }}</td>
<td>{{ $r['sub']?->plan?->name ?? 'none' }}@if($r['sub'])<br><span class="muted small">{{ $r['sub']->status }}</span>@endif</td>
<td>{{ $r['onboarding']['percent'] }}%</td>
<td>@if($h->active)<form method="post" action="{{ route('admin.switch') }}">@csrf<input type="hidden" name="hotel_id" value="{{ $h->id }}"><button class="btn ghost" type="submit">Open</button></form>@endif</td></tr>
@endforeach
</tbody></table></div>

<div class="card" style="margin-top:16px">
<h3>Set up a new hotel</h3>
<form method="post" action="{{ route('admin.chain.store') }}" class="grid g3">@csrf
    <div class="field"><label>Hotel name *</label><input name="name" value="{{ old('name') }}" required></div>
    <div class="field"><label>City</label><input name="city" value="{{ old('city') }}"></div>
    <div class="field"><label>State</label><input name="state" value="{{ old('state') }}"></div>
    <div class="field"><label>Hotel phone</label><input name="phone" value="{{ old('phone') }}"></div>
    <div class="field"><label>Hotel email</label><input type="email" name="email" value="{{ old('email') }}"></div>
    <div class="field"><label>GSTIN</label><input name="gstin" value="{{ old('gstin') }}"></div>
    <div class="field"><label>Website domain (optional)</label><input name="domain" value="{{ old('domain') }}" placeholder="book.theirhotel.com"></div>
    <div class="field"><label>Manager name *</label><input name="manager_name" value="{{ old('manager_name') }}" required></div>
    <div class="field"><label>Manager login email *</label><input type="email" name="manager_email" value="{{ old('manager_email') }}" required></div>
    <div class="field"><label>Plan</label><select name="plan_id"><option value="">No plan (no limits)</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }} - &#8377;{{ number_format($p->monthly_price) }}/month</option>@endforeach</select></div>
    <div class="field"><label style="font-weight:400"><input type="checkbox" name="sample_rooms" value="1"> Add sample room types and rooms</label></div>
    <div><button class="btn" type="submit">Create hotel</button></div>
</form>
<p class="muted small">This creates the hotel, the manager's login (a random password is shown once), message templates, housekeeping checklists, a starter menu and the go-live checklist. Each hotel's data is separate from every other hotel's.</p>
</div>
@endsection
