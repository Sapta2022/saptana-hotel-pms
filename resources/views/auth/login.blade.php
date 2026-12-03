@extends('layouts.public')
@section('title', 'Staff sign in')
@section('content')
<div class="signin"><div class="box">
    <span class="eyebrow">{{ $currentHotel?->name ?? 'Hotel' }}</span>
    <h1>Staff <em>sign in</em></h1>
    <span class="rule" style="margin:10px 0 22px"></span>
    <form method="post" action="{{ route('login.post') }}">@csrf
        <div class="field"><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required autofocus></div>
        <div class="field"><label>Password</label><input type="password" name="password" required></div>
        <div class="field"><label style="font-weight:500;text-transform:none;letter-spacing:0;font-size:.88rem"><input type="checkbox" name="remember" value="1"> Keep me signed in</label></div>
        <button class="btn" type="submit" style="width:100%;padding:12px">Sign in</button>
    </form>
    @if ($errors->any())<div class="flash err" style="margin-top:14px">{{ $errors->first() }}</div>@endif
    @if (app()->environment('local'))<p class="muted small" style="margin-top:14px">Demo: owner@example.com / password</p>@endif
</div></div>
@endsection
