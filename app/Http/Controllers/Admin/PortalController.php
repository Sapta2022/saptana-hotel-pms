<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Portal;

/** A department's own home screen. Staff open their own; the owner and managers can open any department's. */
class PortalController extends Controller
{
    public function show(string $profile)
    {
        $u = auth()->user();
        abort_unless(array_key_exists($profile, config('hotel.roles')) && $profile !== 'owner', 404);
        abort_unless($u->role === $profile || $u->hasRole('manager'), 403);

        [$title, $colour, $about, $actions] = Portal::meta($profile);

        return view('admin.portal', ['profile' => $profile, 'title' => $title, 'colour' => $colour, 'about' => $about, 'actions' => $actions, 'viewer' => $u] + Portal::data($profile, $u));
    }

    /** The Expenses menu item opens the generic expenses list. */
    public function expenses()
    {
        return redirect()->route('admin.resource.index', 'expenses');
    }
}
