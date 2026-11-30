<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\Company;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\Availability;
use App\Services\BookingService;
use App\Support\Activity;
use Illuminate\Http\Request;
use RuntimeException;

class ReservationController extends Controller
{
    public function index(Request $r)
    {
        $q = Reservation::query()->with(['guest', 'roomType', 'room'])->orderByDesc('id');
        if ($r->filled('status')) {
            $q->where('status', $r->input('status'));
        }
        if ($r->filled('source')) {
            $q->where('source', $r->input('source'));
        }
        if ($r->filled('date')) {
            $d = $r->input('date');
            $q->where('check_in', '<=', $d)->where('check_out', '>', $d);
        }
        if ($s = trim((string) $r->input('q'))) {
            $q->where(fn ($w) => $w->where('reference', 'like', '%'.$s.'%')
                ->orWhereHas('guest', fn ($g) => $g->where('name', 'like', '%'.$s.'%')->orWhere('phone', 'like', '%'.$s.'%')));
        }

        return view('admin.reservations.index', ['rows' => $q->paginate(25)->withQueryString()]);
    }

    public function create(Request $r)
    {
        return view('admin.reservations.create', [
            'types' => RoomType::query()->where('active', true)->orderBy('sort')->get(),
            'addons' => Addon::query()->where('active', true)->get(),
            'companies' => Company::query()->where('active', true)->orderBy('name')->get(),
            'plans' => \App\Models\RatePlan::query()->where('active', true)->orderBy('name')->get(),
            'packages' => \App\Models\Package::query()->where('active', true)->orderBy('name')->get(),
            'walkin' => $r->boolean('walkin'),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'room_type_id' => 'required|integer', 'check_in' => 'required|date', 'check_out' => 'required|date|after:check_in',
            'adults' => 'required|integer|min:1', 'children' => 'nullable|integer|min:0',
            'name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email',
            'coupon' => 'nullable|string', 'source' => 'required|string', 'company_id' => 'nullable|integer',
            'special_requests' => 'nullable|string', 'notes' => 'nullable|string', 'room_id' => 'nullable|integer',
            'status' => 'nullable|in:pending,confirmed', 'rate_plan_id' => 'nullable|integer', 'package_id' => 'nullable|integer', 'addons' => 'nullable|array', 'ota_name' => 'nullable|string', 'ota_reference' => 'nullable|string',
        ]);
        $d['addons'] = collect($d['addons'] ?? [])->map(fn ($q) => (int) $q)->filter()->all();
        $d['status'] ??= 'confirmed';

        try {
            $res = BookingService::create($d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        if ($r->boolean('walkin') && $res->check_in->isToday()) {
            return redirect()->route('admin.checkin.form', $res)->with('ok', 'Booking '.$res->reference.' created. Complete the check-in.');
        }

        return redirect()->route('admin.reservations.show', $res)->with('ok', 'Booking '.$res->reference.' created.');
    }

    public function show(Reservation $reservation)
    {
        $reservation->load(['guest', 'roomType', 'room', 'addons', 'company']);
        $free = Availability::freeRooms($reservation->roomType, $reservation->check_in, $reservation->check_out, $reservation->id);

        return view('admin.reservations.show', ['r' => $reservation, 'free' => $free]);
    }

    public function update(Request $request, Reservation $reservation)
    {
        $d = $request->validate(['notes' => 'nullable|string', 'special_requests' => 'nullable|string', 'room_id' => 'nullable|integer']);
        if (! empty($d['room_id'])) {
            $ok = Availability::freeRooms($reservation->roomType, $reservation->check_in, $reservation->check_out, $reservation->id)->contains('id', (int) $d['room_id']);
            if (! $ok) {
                return back()->with('err', 'That room is not free for these dates.');
            }
        }
        $reservation->update($d);
        Activity::log('reservation.updated', $reservation, 'Updated '.$reservation->reference);

        return back()->with('ok', 'Saved.');
    }

    public function confirm(Reservation $reservation)
    {
        abort_unless($reservation->status === 'pending', 422);
        $reservation->update(['status' => 'confirmed']);
        Activity::log('reservation.confirmed', $reservation, $reservation->reference.' confirmed');

        return back()->with('ok', 'Booking confirmed.');
    }

    public function cancel(Request $request, Reservation $reservation)
    {
        try {
            BookingService::cancel($reservation, $request->input('reason', 'Cancelled by staff'));
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Booking cancelled.');
    }

    public function noShow(Reservation $reservation)
    {
        abort_unless(in_array($reservation->status, ['pending', 'confirmed'], true), 422);
        $reservation->update(['status' => 'no_show']);
        Activity::log('reservation.no_show', $reservation, $reservation->reference.' marked no-show');

        return back()->with('ok', 'Marked as no-show.');
    }
}
