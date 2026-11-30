<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\Tenant;
use Illuminate\Http\Request;

class SetupController extends Controller
{
    public function index()
    {
        return view('admin.setup.index', ['hotel' => Tenant::hotel()]);
    }

    public function update(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'tagline' => 'nullable|string|max:200', 'about' => 'nullable|string',
            'address' => 'nullable|string', 'city' => 'nullable|string', 'state' => 'nullable|string',
            'phone' => 'nullable|string', 'whatsapp' => 'nullable|string', 'email' => 'nullable|email', 'gstin' => 'nullable|string|max:20',
            'checkin_time' => 'required|string|max:5', 'checkout_time' => 'required|string|max:5',
            'cancellation_policy' => 'nullable|string', 'free_cancel_days' => 'required|integer|min:0|max:60',
            'advance_percent' => 'required|integer|min:0|max:100',
        ]);
        Tenant::hotel()->update($d);
        Activity::log('hotel.updated', Tenant::hotel(), 'Hotel profile changed');

        return back()->with('ok', 'Hotel details saved.');
    }

    public function rates()
    {
        return view('admin.setup.rates');
    }
}
