<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Availability;
use App\Services\BookingService;
use App\Services\FrontDesk;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

class FrontDeskController extends Controller
{
    public function checkInForm(Reservation $reservation)
    {
        $reservation->load(['guest', 'roomType', 'room', 'stayGuests.guest']);
        $from = $reservation->check_in->gt(today()) ? today() : $reservation->check_in;
        $rooms = Availability::freeRooms($reservation->roomType, $from, $reservation->check_out, $reservation->id);

        return view('admin.frontdesk.checkin', ['r' => $reservation, 'rooms' => $rooms]);
    }

    public function checkIn(Request $request, Reservation $reservation)
    {
        $foreign = $request->boolean('is_foreign');
        $v = $request->validate([
            'room_id' => 'required|integer',
            'name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email',
            'address' => 'nullable|string|max:250', 'city' => 'nullable|string|max:80',
            'nationality' => 'nullable|string|max:60',
            'id_type' => $foreign ? 'nullable|string' : 'required|string', 'id_number' => $foreign ? 'nullable|string|max:60' : 'required|string|max:60',
            'passport_no' => $foreign ? 'required|string|max:30' : 'nullable|string|max:30',
            'passport_expiry' => 'nullable|date', 'date_of_birth' => $foreign ? 'required|date' : 'nullable|date',
            'visa_no' => $foreign ? 'required|string|max:30' : 'nullable|string|max:30', 'visa_type' => 'nullable|string|max:40',
            'visa_expiry' => $foreign ? 'required|date|after_or_equal:today' : 'nullable|date',
            'arrived_india_on' => $foreign ? 'required|date' : 'nullable|date', 'arrived_from' => $foreign ? 'required|string|max:120' : 'nullable|string|max:120',
            'next_destination' => 'nullable|string|max:120', 'purpose_of_visit' => 'nullable|string|max:60',
            'id_photo' => 'nullable|file|mimes:jpg,jpeg,png,pdf,webp|max:5120', 'visa_photo' => 'nullable|file|mimes:jpg,jpeg,png,pdf,webp|max:5120',
            'guest_photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'companions' => 'nullable|array', 'companions.*.name' => 'nullable|string|max:120',
            'companions.*.is_foreign' => 'nullable', 'companions.*.nationality' => 'nullable|string|max:60', 'companions.*.id_type' => 'nullable|string|max:30',
            'companions.*.id_number' => 'nullable|string|max:60', 'companions.*.passport_no' => 'nullable|string|max:30', 'companions.*.visa_no' => 'nullable|string|max:30',
            'companions.*.visa_expiry' => 'nullable|date', 'companions.*.date_of_birth' => 'nullable|date', 'companions.*.arrived_india_on' => 'nullable|date',
            'companions.*.arrived_from' => 'nullable|string|max:120', 'companions.*.next_destination' => 'nullable|string|max:120', 'companions.*.purpose_of_visit' => 'nullable|string|max:60',
            'early' => 'nullable|boolean', 'allow_blacklisted' => 'nullable|boolean',
        ]);

        if (! empty($v['allow_blacklisted']) && ! auth()->user()->hasRole('manager')) {
            return back()->withInput()->with('err', 'Only a manager can allow a guest from the do-not-accept list.');
        }

        $paths = [];
        foreach (['id_photo' => 'id_photo_path', 'visa_photo' => 'visa_photo_path', 'guest_photo' => 'guest_photo_path'] as $input => $col) {
            if ($request->hasFile($input)) {
                $paths[$col] = $request->file($input)->store('guest-docs/'.Tenant::id(), 'local');
            }
        }

        $guest = collect($v)->only(['name', 'phone', 'email', 'address', 'city', 'nationality', 'id_type', 'id_number', 'passport_no', 'passport_expiry',
            'date_of_birth', 'visa_no', 'visa_type', 'visa_expiry', 'arrived_india_on', 'arrived_from', 'next_destination', 'purpose_of_visit'])->all();
        $guest['is_foreign'] = $foreign;

        try {
            FrontDesk::checkIn($reservation, [
                'room_id' => (int) $v['room_id'], 'guest' => $guest, 'paths' => $paths, 'companions' => $v['companions'] ?? [],
                'early' => $request->boolean('early'), 'allow_blacklisted' => $request->boolean('allow_blacklisted'),
            ]);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        $msg = 'Checked in.'.($foreign ? ' Form C is due within '.config('hotel.form_c_hours', 24).' hours.' : '');

        return redirect()->route('admin.reservations.show', $reservation)->with('ok', $msg);
    }

    public function checkOutForm(Reservation $reservation)
    {
        $reservation->load(['guest', 'roomType', 'room', 'addons', 'payments']);
        abort_unless($reservation->status === 'checked_in', 404);

        return view('admin.frontdesk.checkout', ['r' => $reservation]);
    }

    public function checkOut(Request $request, Reservation $reservation)
    {
        $d = $request->validate(['override' => 'nullable|boolean', 'override_reason' => 'nullable|string|max:250', 'shorten' => 'nullable|boolean', 'issue_invoice' => 'nullable|boolean', 'charge_to_company' => 'nullable|boolean']);
        if (! empty($d['override']) && ! auth()->user()->hasRole('manager')) {
            return back()->with('err', 'Only a manager can check out a guest with a balance.');
        }
        try {
            FrontDesk::checkOut($reservation, ['override' => $request->boolean('override'), 'override_reason' => $d['override_reason'] ?? null,
                'shorten' => $request->boolean('shorten'), 'issue_invoice' => $request->boolean('issue_invoice', true),
                'charge_to_company' => $request->boolean('charge_to_company')]);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }
        $inv = $reservation->invoices()->where('status', 'issued')->latest('id')->first();

        return $inv
            ? redirect()->route('admin.invoices.show', $inv)->with('ok', 'Checked out. Invoice '.$inv->number.' is ready to print.')
            : redirect()->route('admin.reservations.show', $reservation)->with('ok', 'Checked out.');
    }

    public function changeRoom(Request $request, Reservation $reservation)
    {
        $d = $request->validate(['room_id' => 'required|integer', 'reason' => 'nullable|string|max:200']);
        try {
            FrontDesk::changeRoom($reservation, Room::query()->findOrFail($d['room_id']), $d['reason'] ?? '');
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Guest moved. The old room is marked dirty.');
    }

    /** Extend, shorten or move the dates of a booking. Prices are recalculated. */
    public function dates(Request $request, Reservation $reservation)
    {
        $d = $request->validate(['check_in' => 'required|date', 'check_out' => 'required|date|after:check_in']);
        try {
            BookingService::reschedule($reservation, Carbon::parse($d['check_in']), Carbon::parse($d['check_out']));
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Dates changed and the price recalculated.');
    }

    public function formC()
    {
        return view('admin.frontdesk.formc', [
            'pending' => FrontDesk::formCPending(),
            'filed' => Reservation::query()->with(['guest', 'room'])->where('form_c_status', 'filed')->orderByDesc('form_c_filed_at')->limit(30)->get(),
        ]);
    }

    public function formCSheet(Reservation $reservation)
    {
        $reservation->load(['room', 'roomType']);

        return view('admin.frontdesk.formc-sheet', ['r' => $reservation, 'people' => $reservation->allGuests()->where('is_foreign', true)]);
    }

    public function formCFiled(Request $request, Reservation $reservation)
    {
        $d = $request->validate(['reference' => 'nullable|string|max:80']);
        FrontDesk::markFormCFiled($reservation, $d['reference'] ?? null);

        return back()->with('ok', 'Form C marked as filed.');
    }
}
