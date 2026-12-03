<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#09090A">
<title>@yield('title', $currentHotel?->name ?? 'Hotel')</title>
<meta name="description" content="@yield('desc', ($currentHotel?->name ?? 'Hotel').' - book direct for the best rate')">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500;1,600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" href="{{ asset('icon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/app.css').'?v='.@filemtime(public_path('css/app.css')) }}">
</head>
<body class="pub @yield('bodyclass')">
<header class="site-head"><div class="wrap">
    <a class="brand" href="{{ route('home') }}"><svg width="34" height="34" viewBox="0 0 40 40" fill="none" stroke="#C9A55C" stroke-width="1.2" aria-hidden="true"><circle cx="20" cy="20" r="3.2" fill="#C9A55C" stroke="none"/><g stroke-linecap="round"><path d="M20 4v8M20 28v8M4 20h8M28 20h8M8.7 8.7l5.7 5.7M25.6 25.6l5.7 5.7M31.3 8.7l-5.7 5.7M14.4 25.6l-5.7 5.7"/></g><g fill="#C9A55C" stroke="none"><circle cx="20" cy="3" r="1.4"/><circle cx="20" cy="37" r="1.4"/><circle cx="3" cy="20" r="1.4"/><circle cx="37" cy="20" r="1.4"/><circle cx="7.9" cy="7.9" r="1.4"/><circle cx="32.1" cy="32.1" r="1.4"/><circle cx="32.1" cy="7.9" r="1.4"/><circle cx="7.9" cy="32.1" r="1.4"/></g></svg><span><b>{{ $currentHotel?->name ?? 'Hotel' }}</b><small>{{ $currentHotel?->city ?: 'Book direct' }}</small></span></a>
    <nav>
        <a href="{{ route('rooms') }}">Rooms</a>
        <a href="{{ route('offers') }}">Offers</a>
        <a href="{{ route('contact') }}">Contact</a>
        <a href="{{ route('manage') }}">My booking</a>
        <a class="cta" href="{{ route('rooms') }}">Book now</a>
    </nav>
</div></header>
@if (session('ok'))<div class="wrap" style="margin-top:14px"><div class="flash">{{ session('ok') }}</div></div>@endif
@if (session('err'))<div class="wrap" style="margin-top:14px"><div class="flash err">{{ session('err') }}</div></div>@endif
@yield('content')
<footer class="site"><div class="wrap">
    <div class="grid g3" style="align-items:start">
        <div><b>{{ $currentHotel?->name }}</b><div style="margin-top:8px">{{ $currentHotel?->address }}@if($currentHotel?->address), @endif{{ $currentHotel?->city }}</div></div>
        <div><div class="eyebrow" style="margin-bottom:8px">Reach us</div>{{ $currentHotel?->phone }}<br>{{ $currentHotel?->email }}</div>
        <div><div class="eyebrow" style="margin-bottom:8px">Guests</div><a href="{{ route('rooms') }}">Rooms &amp; rates</a><br><a href="{{ route('offers') }}">Offers</a><br><a href="{{ route('manage') }}">Manage my booking</a><br><a href="{{ route('login') }}">Staff sign in</a></div>
    </div>
    <div class="small" style="margin-top:28px;padding-top:18px;border-top:1px solid #1f1f23;color:#6d6a62">Hotel software by <a href="https://saptana.in" target="_blank" rel="noopener">Saptana</a>, Kolkata.</div>
</div></footer>
@stack('scripts')
</body>
</html>
