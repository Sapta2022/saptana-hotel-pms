<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title', $currentHotel?->name ?? 'Hotel')</title>
<meta name="description" content="@yield('desc', ($currentHotel?->name ?? 'Hotel').' - book direct for the best rate')">
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="site-head"><div class="wrap">
    <a class="brand" href="{{ route('home') }}">{{ $currentHotel?->name ?? 'Hotel' }}</a>
    <nav>
        <a href="{{ route('rooms') }}">Rooms</a>
        <a href="{{ route('offers') }}">Offers</a>
        <a href="{{ route('contact') }}">Contact</a>
        <a href="{{ route('manage') }}">My booking</a>
    </nav>
</div></header>
@if (session('ok'))<div class="wrap" style="margin-top:14px"><div class="flash">{{ session('ok') }}</div></div>@endif
@if (session('err'))<div class="wrap" style="margin-top:14px"><div class="flash err">{{ session('err') }}</div></div>@endif
@yield('content')
<footer class="site"><div class="wrap">
    <b>{{ $currentHotel?->name }}</b><br>
    {{ $currentHotel?->address }} {{ $currentHotel?->city }}<br>
    {{ $currentHotel?->phone }} &middot; {{ $currentHotel?->email }}
    <div class="small" style="margin-top:8px"><a style="color:#9fb0c8" href="{{ route('login') }}">Staff sign in</a></div>
</div></footer>
@stack('scripts')
</body>
</html>
