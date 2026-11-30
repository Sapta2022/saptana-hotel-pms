<?php

namespace App\Services;

use App\Events\GuestCheckedIn;
use App\Events\GuestCheckedOut;
use App\Events\RoomChanged;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\StayGuest;
use App\Support\Activity;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** The desk's three big moves: check a guest in, move a guest to another room, check a guest out. */
class FrontDesk
{
    /**
     * @param  array  $d  room_id, guest{...id/passport/visa fields}, companions[ [name, age, is_foreign, id_type, id_number, passport_no, ...] ],
     *                    paths{id_photo_path, visa_photo_path, guest_photo_path}, allow_blacklisted, early
     */
    public static function checkIn(Reservation $res, array $d): Reservation
    {
        if (! in_array($res->status, ['pending', 'confirmed'], true)) {
            throw new RuntimeException('Only a booking that has not arrived yet can be checked in.');
        }
        if ($res->check_in->gt(today()) && empty($d['early'])) {
            throw new RuntimeException('Arrival is booked for '.$res->check_in->format('d M').'. Tick "early arrival" to check in now.');
        }
        $res->loadMissing('guest');
        if ($res->guest?->blacklisted && empty($d['allow_blacklisted'])) {
            throw new RuntimeException('This guest is on the do-not-accept list: '.($res->guest->blacklist_reason ?: 'no reason noted').'. A manager can allow it.');
        }

        $from = $res->check_in->gt(today()) ? today() : $res->check_in;
        $room = Room::query()->findOrFail($d['room_id']);
        if (! Availability::freeRooms($room->room_type_id, $from, $res->check_out, $res->id)->contains('id', $room->id)) {
            throw new RuntimeException('Room '.$room->number.' is not free for this stay.');
        }

        return DB::transaction(function () use ($res, $d, $room, $from) {
            $guest = $res->guest ?? Guest::create(['name' => $d['guest']['name'] ?? 'Guest']);
            $guest->fill(array_filter($d['guest'] ?? [], fn ($v) => $v !== null && $v !== ''));
            foreach (($d['paths'] ?? []) as $col => $path) {
                $guest->{$col} = $path;
            }
            $guest->save();

            $people = collect([$guest]);
            foreach ($d['companions'] ?? [] as $c) {
                if (blank($c['name'] ?? null)) {
                    continue;
                }
                $g = Guest::create(array_filter([
                    'name' => $c['name'], 'is_foreign' => (bool) ($c['is_foreign'] ?? false), 'nationality' => $c['nationality'] ?? null,
                    'id_type' => $c['id_type'] ?? null, 'id_number' => $c['id_number'] ?? null, 'passport_no' => $c['passport_no'] ?? null,
                    'visa_no' => $c['visa_no'] ?? null, 'visa_expiry' => $c['visa_expiry'] ?? null, 'date_of_birth' => $c['date_of_birth'] ?? null,
                    'arrived_india_on' => $c['arrived_india_on'] ?? null, 'arrived_from' => $c['arrived_from'] ?? null,
                    'next_destination' => $c['next_destination'] ?? null, 'purpose_of_visit' => $c['purpose_of_visit'] ?? null,
                    'phone' => $guest->phone,
                ], fn ($v) => $v !== null && $v !== ''));
                StayGuest::firstOrCreate(['reservation_id' => $res->id, 'guest_id' => $g->id]);
                $people->push($g);
            }

            $now = now();
            $attrs = ['status' => 'checked_in', 'room_id' => $room->id, 'room_type_id' => $room->room_type_id, 'checked_in_at' => $now, 'guest_id' => $guest->id];
            if ($res->check_in->gt(today())) {
                // Arriving early: the stay now starts today and is priced for the nights actually booked.
                BookingService::reschedule($res, today(), $res->check_out, $room->id);
            }
            if ($people->contains(fn ($p) => $p->is_foreign)) {
                $attrs += ['form_c_status' => 'pending', 'form_c_due_at' => $now->copy()->addHours((int) config('hotel.form_c_hours', 24))];
            }
            $res->update($attrs);

            Activity::log('guest.checked_in', $res, $guest->name.' checked in to room '.$room->number);
            if ($attrs['form_c_status'] ?? false) {
                Activity::notify('Form C due', $guest->name.' (room '.$room->number.') - file within '.config('hotel.form_c_hours', 24).' hours', '/admin/form-c', 'manager');
            }
            event(new GuestCheckedIn($res->fresh()));

            return $res->fresh();
        });
    }

    public static function changeRoom(Reservation $res, Room $to, string $reason = ''): Reservation
    {
        if ($res->status !== 'checked_in') {
            throw new RuntimeException('Only an in-house guest can be moved to another room.');
        }
        $from = $res->room;
        if ($from && $from->id === $to->id) {
            throw new RuntimeException('The guest is already in that room.');
        }
        if (! Availability::freeRooms($to->room_type_id, today(), $res->check_out, $res->id)->contains('id', $to->id)) {
            throw new RuntimeException('Room '.$to->number.' is not free for the rest of the stay.');
        }
        $res->update(['room_id' => $to->id, 'room_type_id' => $to->room_type_id]);
        $from?->update(['status' => 'dirty']);
        Activity::log('guest.room_changed', $res, ($from ? 'Room '.$from->number : 'No room').' to room '.$to->number.($reason ? ': '.$reason : ''));
        event(new RoomChanged($res, $from, $to));

        return $res->fresh();
    }

    /**
     * @param  array  $d  override (bool), override_reason, shorten (bool), issue_invoice (bool), charge_to_company (bool)
     */
    public static function checkOut(Reservation $res, array $d = []): Reservation
    {
        if ($res->status !== 'checked_in') {
            throw new RuntimeException('Only an in-house guest can be checked out.');
        }
        if (! empty($d['shorten']) && today()->lt($res->check_out) && today()->gt($res->check_in)) {
            $res = BookingService::reschedule($res, $res->check_in, today());
        }

        $balance = $res->balance();
        $credit = null;
        if ($balance > 0.009 && ! empty($d['charge_to_company'])) {
            if (! $res->company_id) {
                throw new RuntimeException('This booking has no company account to charge.');
            }
            $company = $res->company;
            $room = \App\Support\CompanyLedger::available($company);
            if ($room !== null && $balance > $room && empty($d['override'])) {
                throw new RuntimeException($company->name.' has only '.Money::inr(max(0, $room)).' of credit left. A manager can override.');
            }
            $credit = $company;
        } elseif ($balance > 0.009) {
            if (empty($d['override'])) {
                throw new RuntimeException('Balance of '.Money::inr($balance).' is still due. Take payment, charge it to a company account, or ask a manager to check out with a reason.');
            }
            if (blank($d['override_reason'] ?? null)) {
                throw new RuntimeException('Give a reason for checking out with a balance.');
            }
        }

        return DB::transaction(function () use ($res, $d, $balance, $credit) {
            if ($credit) {
                $p = \App\Models\Payment::create([
                    'reservation_id' => $res->id, 'company_id' => $credit->id, 'type' => 'credit', 'method' => 'company_credit', 'status' => 'paid',
                    'amount' => $balance, 'paid_at' => now(), 'user_id' => auth()->id(), 'note' => 'Charged to company account',
                ]);
                Activity::log('company.charged', $p, Money::inr($balance).' charged to '.$credit->name.' for '.$res->reference);
                $balance = 0;
            }
            $res->update(['status' => 'checked_out', 'checked_out_at' => now()]);
            $res->room?->update(['status' => 'dirty']);
            $res->guest?->increment('stays_count');

            if ($balance > 0.009) {
                $note = 'Checked out with balance '.Money::inr($balance).': '.($d['override_reason'] ?? '');
                $res->update(['notes' => trim($res->notes."\n".$note)]);
                Activity::log('guest.checkout_with_balance', $res, $note);
            }
            Activity::log('guest.checked_out', $res, ($res->guest?->name ?? 'Guest').' checked out of room '.($res->room?->number ?? '-'));

            $invoice = null;
            if ($d['issue_invoice'] ?? true) {
                try {
                    $invoice = collect(FolioService::issueAll($res))->first();
                } catch (RuntimeException) {
                    // nothing to bill or already billed: not a reason to stop the checkout
                }
            }
            Messenger::send('thank_you', $res);
            if ($invoice) {
                Messenger::send('invoice', $res, ['invoice_no' => $invoice->number, 'amount' => Money::inr($invoice->grand_total)]);
            }
            event(new GuestCheckedOut($res->fresh()));

            return $res->fresh();
        });
    }

    /** Foreign guests whose Form C is still to be filed, soonest deadline first. */
    public static function formCPending()
    {
        return Reservation::query()->with(['guest', 'room', 'stayGuests.guest'])->where('form_c_status', 'pending')->orderBy('form_c_due_at')->get();
    }

    public static function markFormCFiled(Reservation $res, ?string $reference, ?Carbon $when = null): void
    {
        $res->update(['form_c_status' => 'filed', 'form_c_filed_at' => $when ?? now(), 'form_c_reference' => $reference]);
        Activity::log('formc.filed', $res, 'Form C marked filed for '.$res->reference.($reference ? ' (ref '.$reference.')' : ''));
    }
}
