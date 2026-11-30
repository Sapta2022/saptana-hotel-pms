<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#14202b">
<link rel="manifest" href="{{ route('manifest') }}">
<title>@yield('title', 'Back office') - {{ $currentHotel?->name }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@php
    $u = auth()->user();
    $nav = [
        'Daily' => [['dashboard','admin.dashboard','Dashboard'],['reservations','admin.reservations.index','Reservations'],['roomchart','admin.chart','Room chart'],['reservations','admin.formc.index','Form C (foreign guests)'],['guests','admin.guests.index','Guests']],
        'Money' => [['billing','admin.billing.index','Billing & folios'],['billing','admin.cash.index','Cash shifts'],['billing','admin.company-accounts.index','Company accounts'],['audit','admin.audit.index','Night audit'],['reports','admin.reports.index','Reports'],['reports','admin.tally.index','Tally export']],
        'Operations' => [['housekeeping','admin.housekeeping.index','Housekeeping'],['maintenance','admin.maintenance.index','Maintenance'],['housekeeping','admin.lostfound.index','Lost & found'],['pos','admin.pos.index','Restaurant orders'],['pos','admin.pos.kitchen','Kitchen screen'],['services','admin.services.index','Room charges'],['messages','admin.messages.index','Messages']],
        'Revenue' => [['rates','admin.rates.index','Rates & plans'],['distribution','admin.channels.index','OTA & channels']],
        'People' => [['hr','admin.hr.index','Staff & HR'],['hr','admin.hr.roster','Roster'],['hr','admin.hr.attendance','Attendance'],['hr','admin.hr.leave','Leave'],['payroll','admin.payroll.index','Payroll']],
        'Setup' => [['setup','admin.setup.index','Hotel setup'],['setup','admin.checklist.index','Go-live checklist'],['chain','admin.chain.index','Chain & SaaS']],
    ];
@endphp
<div class="app">
<aside class="side">
    <div class="logo">{{ $currentHotel?->name ?? 'Hotel' }}</div>
    @foreach ($nav as $group => $items)
        @php $shown = collect($items)->filter(fn($i) => \App\Support\Access::allows($u, $i[0]) && \Illuminate\Support\Facades\Route::has($i[1])); @endphp
        @if ($shown->count())
            <div class="grp">{{ $group }}</div>
            @foreach ($shown as $i)
                <a href="{{ route($i[1]) }}" class="{{ request()->routeIs($i[1].'*') ? 'on' : '' }}">{{ $i[2] }}</a>
            @endforeach
        @endif
    @endforeach
    <div class="grp">Account</div>
    <a href="{{ route('staff.app') }}">Staff app</a>
    <a href="{{ route('home') }}" target="_blank">View website</a>
    <form method="post" action="{{ route('logout') }}">@csrf<a href="#" onclick="this.closest('form').submit();return false">Sign out</a></form>
</aside>
<main class="main">
    <div class="topbar">
        <div class="muted small">{{ $u->name }} &middot; {{ $u->roleLabel() }}</div>
        @php $switch = $u->isOwner() || count($u->accessibleHotelIds()) > 1; @endphp
        @if ($switch)
            <form method="post" action="{{ route('admin.switch') }}">@csrf
                <select name="hotel_id" onchange="this.form.submit()">
                    @foreach (\App\Models\Hotel::query()->whereIn('id', $u->isOwner() ? \App\Models\Hotel::pluck('id') : $u->accessibleHotelIds())->get() as $h)
                        <option value="{{ $h->id }}" @selected($currentHotel?->id === $h->id)>{{ $h->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>
    @if (($planNotice = \App\Services\Subscriptions::notice()) && $u->hasRole('manager'))<div class="flash err">{{ $planNotice }}</div>@endif
    @if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
    @if (session('err'))<div class="flash err">{{ session('err') }}</div>@endif
    @if ($errors->any())<div class="flash err">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif
    @yield('content')
</main>
</div>
<div class="toast" id="toast"></div>
<script src="{{ asset('js/app.js') }}"></script>
@stack('scripts')
</body>
</html>
