<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#14202b">
<link rel="manifest" href="{{ route('manifest') }}">
<title>@yield('title', 'Back office') - {{ $currentHotel?->name }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500;1,600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" href="{{ asset('icon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/app.css').'?v='.@filemtime(public_path('css/app.css')) }}">
</head>
<body>
@php
    $u = auth()->user();
    $accent = $u->isOwner() ? '#C9A55C' : \App\Support\Portal::meta($u->role)[1];
    $hotelCount = \App\Models\Hotel::query()->count();
    $multi = \App\Support\AppSettings::multiHotel();
    // [module, route name, label, route params]
    $nav = [
        'Daily' => [['dashboard','admin.dashboard','Home / dashboard'],['reservations','admin.reservations.index','Reservations'],['roomchart','admin.chart','Room chart'],['reservations','admin.formc.index','Form C (foreign guests)'],['guests','admin.guests.index','Guests']],
        'Money' => [['billing','admin.billing.index','Billing & folios'],['billing','admin.cash.index','Cash shifts'],['billing','admin.company-accounts.index','Company accounts'],['audit','admin.audit.index','Night audit'],['expenses','admin.expenses.index','Expenses'],['reports','admin.reports.index','Reports'],['reports','admin.tally.index','Tally export']],
        'Rooms & services' => [['housekeeping','admin.housekeeping.index','Housekeeping'],['maintenance','admin.maintenance.index','Maintenance'],['laundry','admin.laundry.index','Laundry'],['housekeeping','admin.lostfound.index','Lost & found'],['services','admin.services.index','Room charges']],
        'Restaurant' => [['pos','admin.pos.index','Orders & tables'],['pos','admin.pos.kitchen','Kitchen screen'],['pos','admin.pos.menu','Menu availability']],
        'Store & purchase' => [['inventory','admin.stock.index','Stock'],['requisitions','admin.requests.index','Stock requests'],['purchase','admin.purchase.index','Purchase orders'],['purchase','admin.resource.index','Suppliers',['suppliers']],['inventory','admin.resource.index','Stock items (add / edit)',['stock-items']]],
        'Events & spa' => [['banquet','admin.banquet.index','Banquets & events'],['banquet','admin.resource.index','Banquet halls',['banquet-halls']],['spa','admin.spa.index','Spa schedule'],['spa','admin.resource.index','Spa treatments',['spa-treatments']]],
        'Payables & costing' => [['payables','admin.payables.index','Supplier payments'],['recipes','admin.recipes.index','Recipe costing']],
        'Revenue' => [['rates','admin.rates.index','Rates & plans'],['distribution','admin.channels.index','OTA & channels'],['messages','admin.messages.index','Messages']],
        'People' => [['departments','admin.departments.index','Departments & logins'],['hr','admin.hr.index','Staff & HR'],['hr','admin.hr.roster','Roster'],['hr','admin.hr.attendance','Attendance'],['hr','admin.hr.leave','Leave'],['payroll','admin.payroll.index','Payroll']],
        'Setup' => [['setup','admin.setup.index','Hotel setup'],['setup','admin.checklist.index','Go-live checklist']],
    ];
    $isHead = $u->is_head && ! \App\Support\Access::allows($u, 'departments');
    $here = url()->current();
    $meta = \App\Support\Portal::meta($u->isOwner() ? 'manager' : $u->role);
@endphp
<style>:root{--brand:{{ $accent }}}.side .logo small{display:block;font-weight:500;font-size:.72rem;color:#9fb0c8;margin-top:2px}.side .logo{border-bottom:1px solid #26262a;position:relative}.side .logo::after{content:'';position:absolute;left:10px;bottom:-1px;width:46px;height:2px;background:{{ $accent }}}</style>
<div class="app">
<aside class="side">
    <div class="logo">{{ $currentHotel?->name ?? 'Hotel' }}<small>{{ $u->isOwner() ? 'Owner - all hotels, all departments' : $meta[0] }}</small></div>
    @if ($u->isOwner())
        <div class="grp">{{ $multi ? 'Hotels' : 'My hotel' }} @if($hotelCount > 1)({{ $hotelCount }})@endif</div>
        <a href="{{ route('admin.chain.index') }}" class="{{ request()->routeIs('admin.chain.*') ? 'on' : '' }}">{{ $hotelCount > 1 ? 'All hotels & compare' : ($multi ? 'My hotels' : 'Hotel overview') }}</a>
        @if ($multi)<a href="{{ route('admin.chain.index') }}#new">+ Add another hotel</a>@endif
    @endif
    @if (! $u->isOwner())<a href="{{ route('admin.portal', $u->role) }}" class="{{ request()->routeIs('admin.portal') ? 'on' : '' }}">My workspace</a>@endif
    @foreach ($nav as $group => $items)
        @php $shown = collect($items)->filter(fn($i) => \App\Support\Access::allows($u, $i[0]) && \Illuminate\Support\Facades\Route::has($i[1])); @endphp
        @if ($shown->count())
            <div class="grp">{{ $group }}</div>
            @foreach ($shown as $i)
                @php $href = route($i[1], $i[3] ?? []); @endphp
                <a href="{{ $href }}" class="{{ empty($i[3]) ? (request()->routeIs($i[1].'*') ? 'on' : '') : ($here === $href ? 'on' : '') }}">{{ $i[2] }}</a>
            @endforeach
        @endif
    @endforeach
    @if ($isHead)<div class="grp">My team</div><a href="{{ route('admin.departments.index') }}">Add / edit my team</a>@endif
    <div class="grp">Account</div>
    <a href="{{ route('staff.app') }}">Staff app (phone)</a>
    <a href="{{ route('home') }}" target="_blank">View website</a>
    <form method="post" action="{{ route('logout') }}">@csrf<a href="#" onclick="this.closest('form').submit();return false">Sign out</a></form>
</aside>
<main class="main">
    <div class="topbar">
        <div class="muted small">{{ $u->name }} &middot; {{ $u->roleLabel() }}</div>
        @php $switch = ($u->isOwner() && $hotelCount > 1) || count($u->accessibleHotelIds()) > 1; @endphp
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
