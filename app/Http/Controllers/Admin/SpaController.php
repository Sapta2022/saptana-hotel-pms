<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\SpaBooking;
use App\Models\SpaTreatment;
use App\Services\SpaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

class SpaController extends Controller
{
    public function index(Request $r)
    {
        $day = Carbon::parse($r->input('date', today()->toDateString()));
        $mine = auth()->user()->role === 'spa' && ! auth()->user()->is_head;
        $bookings = SpaBooking::query()->with(['treatment', 'therapist', 'room'])->whereDate('starts_at', $day)
            ->when($mine, fn ($q) => $q->where('therapist_id', auth()->id()))->orderBy('starts_at')->get();

        return view('admin.spa.index', ['day' => $day, 'bookings' => $bookings, 'therapists' => SpaService::therapists(), 'mine' => $mine]);
    }

    public function create()
    {
        return view('admin.spa.create', [
            'inHouse' => Reservation::query()->with(['guest', 'room'])->where('status', 'checked_in')->whereNotNull('room_id')->get()->sortBy(fn ($x) => $x->room->number),
            'treatments' => SpaTreatment::query()->where('active', true)->orderBy('name')->get(), 'therapists' => SpaService::therapists(),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['treatment_id' => 'required|integer', 'therapist_id' => 'nullable|integer', 'kind' => 'required|in:guest,walk_in', 'room_id' => 'nullable|integer', 'customer_name' => 'nullable|string|max:120',
            'customer_phone' => 'nullable|string|max:30', 'starts_at' => 'required|date', 'notes' => 'nullable|string|max:300']);
        try {
            $b = SpaService::book($d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.spa.show', $b)->with('ok', $b->number.' booked.');
    }

    public function show(SpaBooking $booking)
    {
        return view('admin.spa.show', ['b' => $booking->load(['treatment', 'therapist', 'room', 'reservation.guest'])]);
    }

    public function status(SpaBooking $booking, string $to)
    {
        try {
            SpaService::setStatus($booking, $to);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', $booking->number.' marked '.str_replace('_', ' ', $to).'.');
    }

    public function charge(Request $r, SpaBooking $booking)
    {
        $d = $r->validate(['payment_method' => 'nullable|in:cash,upi,card']);
        try {
            SpaService::charge($booking, $d['payment_method'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', ($d['payment_method'] ?? null) ? 'Payment taken.' : 'Charged to room '.$booking->room?->number.'.');
    }
}
