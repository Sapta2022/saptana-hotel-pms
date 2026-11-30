@extends('layouts.public')
@section('title', 'Staff sign in')
@section('content')
<div class="wrap" style="max-width:420px;margin-top:50px">
    <div class="card">
        <h1>Staff sign in</h1>
        <form method="post" action="{{ route('login.post') }}">@csrf
            <div class="field"><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required autofocus></div>
            <div class="field"><label>Password</label><input type="password" name="password" required></div>
            <div class="field"><label style="font-weight:400"><input type="checkbox" name="remember" value="1"> Keep me signed in</label></div>
            <button class="btn" type="submit">Sign in</button>
        </form>
        @if (app()->environment('local'))<p class="muted small" style="margin-top:14px">Demo: owner@example.com / password</p>@endif
    </div>
</div>
@endsection
