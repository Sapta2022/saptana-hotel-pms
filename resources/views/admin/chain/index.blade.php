@extends('layouts.admin')
@section('title', 'Hotels')
@section('content')
<div class="topbar"><h1>{{ count($rows) > 1 ? 'All hotels' : ($multi ? 'My hotels' : 'Hotel overview') }}</h1>@if ($multi)<div>
    <a class="btn" href="#new">+ Add a hotel</a>
    @if ($sell)<a class="btn ghost" href="{{ route('admin.resource.index', 'subscription-plans') }}">Plans</a>
    <a class="btn ghost" href="{{ route('admin.chain.invoices.csv') }}">Invoices (CSV)</a>@endif</div>@endif</div>
@if (! $multi)
<div class="card" style="margin-bottom:14px;border-left:5px solid var(--gold)"><b>You run one hotel, so there is nothing else to set up.</b>
    <p class="muted" style="margin:6px 0 10px">Everything works for a single hotel on its own. If you open a second property later, turn on multiple hotels. Each hotel then gets its own rooms, rates, staff, departments, stock and bills, completely separate.</p>
    <form method="post" action="{{ route('admin.chain.multi') }}" onsubmit="return confirm('Turn on multiple hotels? You can switch it off again while you still have one hotel.')">@csrf<input type="hidden" name="on" value="1"><button class="btn ghost" type="submit">I run more than one hotel</button></form></div>
@elseif (count($rows) < 2)
<div class="card" style="margin-bottom:14px;border-left:5px solid var(--gold)"><b>Multiple hotels is on.</b>
    <p class="muted" style="margin:6px 0 0">Add your next property with <a href="#new">Add a hotel</a> below: it gets its own rooms, rates, staff, departments, stock and bills, completely separate.</p>
    <form method="post" action="{{ route('admin.chain.multi') }}" style="margin-top:8px">@csrf<input type="hidden" name="on" value="0"><button class="btn sm ghost" type="submit">Turn off, I only have one hotel</button></form></div>
@else
<p class="muted">Each hotel has its own rooms, rates, departments, staff logins, stock and bills. Use <b>Open</b> to work inside a hotel, or the switcher at the top of any page. Staff only ever see the hotel they belong to.</p>
@endif
<div class="stats">
    <div class="stat"><b>{{ count($rows) }}</b><span>Hotels</span></div>
    <div class="stat"><b>{{ $totals['rooms'] }}</b><span>Rooms</span></div>
    <div class="stat"><b>{{ $totals['available'] ? round($totals['occupied'] / $totals['available'] * 100) : 0 }}%</b><span>Occupancy today</span></div>
    <div class="stat"><b>&#8377;{{ number_format($totals['today']) }}</b><span>Revenue today</span></div>
    <div class="stat"><b>&#8377;{{ number_format($totals['mtd']) }}</b><span>Revenue this month</span></div>
    @if ($sell)<div class="stat"><b style="color:{{ $totals['due'] > 0 ? '#c0392b' : '#1b8a5a' }}">&#8377;{{ number_format($totals['due']) }}</b><span>Subscription due</span></div>@endif
</div>
<div class="tablewrap"><table>
<thead><tr><th>Hotel</th><th>Rooms</th><th>In house</th><th>Occupancy</th><th>Arrivals</th><th>Departures</th><th>Revenue today</th><th>This month</th>@if ($sell)<th>Plan</th>@endif<th>Go-live</th><th>Staff</th><th></th></tr></thead><tbody>
@foreach ($rows as $r)
@php $h = $r['hotel']; $d = $r['day']; @endphp
<tr @if(! $h->active) style="opacity:.55" @endif>
<td><a href="{{ route('admin.chain.hotel', $h) }}"><b>{{ $h->name }}</b></a><br><span class="muted small">{{ $h->city }}{{ $h->active ? '' : ' - switched off' }}</span></td>
<td>{{ $r['rooms'] }}</td><td>{{ $d['in_house'] }}</td><td>{{ $d['occupancy'] }}%</td><td>{{ $d['arrivals'] }} <span class="muted small">+{{ $r['arriving'] }} due</span></td><td>{{ $d['departures'] }}</td>
<td>&#8377;{{ number_format($d['total_revenue']) }}</td><td>&#8377;{{ number_format($r['mtd']) }}</td>
@if ($sell)<td>{{ $r['sub']?->plan?->name ?? 'none' }}@if($r['sub'])<br><span class="muted small">{{ $r['sub']->status }}</span>@endif</td>@endif
<td>{{ $r['onboarding']['percent'] }}%</td><td>{{ $r['staff'] }}</td>
<td style="white-space:nowrap">@if($h->active)<form method="post" action="{{ route('admin.switch') }}" style="display:inline">@csrf<input type="hidden" name="hotel_id" value="{{ $h->id }}"><button class="btn sm" type="submit">Open</button></form>@endif
<a class="btn sm ghost" href="{{ route('admin.chain.hotel', $h) }}">Manage</a></td></tr>
@endforeach
</tbody></table></div>

@if ($multi)
<div class="card" style="margin-top:16px" id="new">
<h3>Add a hotel</h3>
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
    @if ($sell)<div class="field"><label>Plan</label><select name="plan_id"><option value="">No plan (no limits)</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }} - &#8377;{{ number_format($p->monthly_price) }}/month</option>@endforeach</select></div>@endif
    <div class="field"><label style="font-weight:400"><input type="checkbox" name="sample_rooms" value="1"> Add sample room types and rooms</label></div>
    <div><button class="btn" type="submit">Create hotel</button></div>
</form>
<p class="muted small">This creates the hotel, its manager's login (a random password is shown once), the ten standard departments (Front Office, Housekeeping, Restaurant, Kitchen, Laundry, Maintenance, Accounts, HR, Store and Management), message templates, housekeeping checklists, a starter menu and the go-live checklist. The manager then adds the department users from Departments &amp; logins. Each hotel's data is separate from every other hotel's.</p>
</div>
@endif
<form method="post" action="{{ route('admin.chain.selling') }}" style="margin-top:18px" onsubmit="return confirm('{{ $sell ? 'Turn off plans and subscription billing? Every feature goes back on for every hotel.' : 'Turn on plans and subscription billing? This is only for selling the system as a monthly subscription.' }}')">@csrf<input type="hidden" name="on" value="{{ $sell ? 0 : 1 }}"><button class="btn sm ghost" type="submit">{{ $sell ? 'Turn off plans and subscription billing' : 'I sell this system as a monthly subscription' }}</button>@if (! $sell)<span class="muted small"> Leave this off if you sell it once: every feature is on for every hotel.</span>@endif</form>
@endsection
