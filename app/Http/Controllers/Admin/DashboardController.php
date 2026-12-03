<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\StaffNotification;
use App\Support\Tenant;

class DashboardController extends Controller
{
    public function index()
    {
        // Department staff land on their own workspace; the owner, managers and front desk keep the hotel-wide dashboard.
        $role = auth()->user()->role;
        if (! in_array($role, ['owner', 'manager', 'front_desk'], true)) {
            return redirect()->route('admin.portal', $role);
        }
        $today = today()->toDateString();
        $rooms = Room::query()->where('active', true)->count();
        $inHouse = Reservation::query()->where('status', 'checked_in')->count();
        $arrivals = Reservation::query()->with(['guest', 'roomType', 'room'])->whereIn('status', ['pending', 'confirmed'])->where('check_in', $today)->get();
        $departures = Reservation::query()->with(['guest', 'roomType', 'room'])->where('status', 'checked_in')->where('check_out', $today)->get();
        $pending = Reservation::query()->with(['guest', 'roomType'])->where('status', 'pending')->orderBy('check_in')->limit(8)->get();
        $next7 = Reservation::query()->whereIn('status', ['confirmed', 'checked_in', 'pending'])->where('check_in', '>=', $today)->where('check_in', '<', today()->addDays(7)->toDateString())->count();
        $stats = [
            'Occupancy tonight' => $rooms ? round($inHouse / $rooms * 100).'%' : '0%',
            'In house' => $inHouse,
            'Arrivals today' => $arrivals->count(),
            'Departures today' => $departures->count(),
            'Bookings next 7 days' => $next7,
            'Dirty rooms' => Room::query()->where('status', 'dirty')->count(),
            'Form C pending' => Reservation::query()->where('form_c_status', 'pending')->count(),
        ];
        $alerts = StaffNotification::query()
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', auth()->id()))
            ->where(fn ($q) => $q->whereNull('role')->orWhere('role', auth()->user()->role))
            ->latest()->limit(8)->get();

        $glance = auth()->user()->hasRole('manager') ? \App\Support\Portal::glance() : [];

        return view('admin.dashboard', compact('stats', 'arrivals', 'departures', 'pending', 'alerts', 'glance'));
    }
}
