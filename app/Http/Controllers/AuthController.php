<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function show()
    {
        return Auth::check() ? redirect()->route('admin.dashboard') : view('auth.login');
    }

    public function login(Request $r)
    {
        $cred = $r->validate(['email' => 'required|email', 'password' => 'required']);

        if (! Auth::attempt($cred + ['active' => true], $r->boolean('remember'))) {
            return back()->withInput($r->only('email'))->with('err', 'Email or password is not correct.');
        }

        $r->session()->regenerate();
        $r->user()->forceFill(['last_login_at' => now()])->save();
        \App\Support\Tenant::set($r->user()->hotel_id);
        Activity::log('auth.login', $r->user(), $r->user()->name.' signed in');

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function switchHotel(Request $r)
    {
        $id = (int) $r->input('hotel_id');
        $u = $r->user();
        $allowed = $u->isOwner() ? \App\Models\Hotel::pluck('id')->all() : $u->accessibleHotelIds();
        abort_unless(in_array($id, $allowed, true), 403);
        $r->session()->put('hotel_id', $id);

        return redirect()->route('admin.dashboard');
    }
}
