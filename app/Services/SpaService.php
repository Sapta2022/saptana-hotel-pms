<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SpaBooking;
use App\Models\SpaTreatment;
use App\Models\User;
use App\Support\Activity;
use App\Support\CashDesk;
use App\Support\Money;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Spa and wellness: treatments, therapist schedule (no double booking), and a bill to the room or at the counter. */
class SpaService
{
    public const KINDS = ['guest' => 'In-house guest', 'walk_in' => 'Outside customer'];

    public const STATUSES = ['booked' => 'Booked', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No show'];

    public static function therapists()
    {
        return User::query()->where('hotel_id', Tenant::id())->where('role', 'spa')->where('active', true)->orderBy('name')->get();
    }

    public static function busy(int $therapistId, Carbon $from, Carbon $to, ?int $exceptId = null): ?SpaBooking
    {
        return SpaBooking::query()->where('therapist_id', $therapistId)->whereIn('status', ['booked', 'in_progress'])
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->first();
    }

    /** @param array $d treatment_id, therapist_id, kind, room_id, customer_name, customer_phone, starts_at, notes */
    public static function book(array $d): SpaBooking
    {
        $t = SpaTreatment::query()->where('active', true)->find($d['treatment_id'] ?? 0) ?? throw new RuntimeException('Choose a treatment.');
        $kind = $d['kind'] ?? 'guest';
        $res = null;
        $room = null;
        if ($kind === 'guest') {
            $room = Room::query()->find($d['room_id'] ?? 0);
            $res = $room ? Reservation::query()->where('room_id', $room->id)->where('status', 'checked_in')->first() : null;
            if (! $room || ! $res) {
                throw new RuntimeException('Pick a room with a guest checked in.');
            }
        } elseif (blank($d['customer_name'] ?? null)) {
            throw new RuntimeException('Enter the customer\'s name.');
        }
        $start = Carbon::parse($d['starts_at']);
        if ($start->isPast() && $start->diffInHours(now()) > 12) {
            throw new RuntimeException('That start time has already passed.');
        }
        $end = $start->copy()->addMinutes($t->duration_min);
        $therapistId = $d['therapist_id'] ?? null;
        if ($therapistId) {
            if (! self::therapists()->contains('id', (int) $therapistId)) {
                throw new RuntimeException('Choose a therapist from the spa team.');
            }
            if ($c = self::busy((int) $therapistId, $start, $end)) {
                throw new RuntimeException('That therapist is busy with '.$c->number.' from '.$c->starts_at->format('H:i').' to '.$c->ends_at->format('H:i').'.');
            }
        }

        return DB::transaction(function () use ($d, $t, $kind, $res, $room, $start, $end, $therapistId) {
            $seq = (int) SpaBooking::query()->lockForUpdate()->max('seq') + 1;
            $tax = Gst::tax((float) $t->price, (float) $t->gst_rate);
            $b = SpaBooking::create(['number' => 'S-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT), 'seq' => $seq, 'treatment_id' => $t->id, 'therapist_id' => $therapistId ?: null, 'kind' => $kind,
                'reservation_id' => $res?->id, 'room_id' => $room?->id, 'customer_name' => $kind === 'guest' ? $res->guest?->name : $d['customer_name'], 'customer_phone' => $d['customer_phone'] ?? null,
                'starts_at' => $start, 'ends_at' => $end, 'status' => 'booked', 'price' => $t->price, 'tax_total' => $tax, 'total' => round((float) $t->price + $tax, 2), 'notes' => $d['notes'] ?? null, 'created_by' => auth()->id()]);
            Activity::log('spa.booked', $b, $b->number.' '.$t->name.' at '.$start->format('d M H:i'));
            if ($therapistId) {
                Activity::notify('Spa booking', $t->name.' at '.$start->format('d M H:i').' ('.$b->customer_name.')', '/admin/spa', null, (int) $therapistId);
            }

            return $b;
        });
    }

    public static function setStatus(SpaBooking $b, string $to): void
    {
        $allowed = ['in_progress' => ['booked'], 'completed' => ['in_progress', 'booked'], 'cancelled' => ['booked'], 'no_show' => ['booked']];
        if (! isset($allowed[$to]) || ! in_array($b->status, $allowed[$to], true)) {
            throw new RuntimeException($b->number.' is '.$b->status.', so it cannot be marked '.$to.'.');
        }
        if ($to === 'completed' && ! $b->charged) {
            throw new RuntimeException('Charge it first (to the room or take payment), then mark it completed.');
        }
        $b->update(['status' => $to]);
        Activity::log('spa.'.$to, $b, $b->number.' marked '.$to);
    }

    /** With no method the bill goes on the guest's room; otherwise it is paid at the counter. */
    public static function charge(SpaBooking $b, ?string $method = null): void
    {
        if ($b->charged) {
            throw new RuntimeException('Already charged.');
        }
        if (! in_array($b->status, ['booked', 'in_progress'], true)) {
            throw new RuntimeException($b->number.' is '.$b->status.' and cannot be charged.');
        }
        DB::transaction(function () use ($b, $method) {
            if ($method) {
                Payment::create(['spa_booking_id' => $b->id, 'type' => 'payment', 'method' => $method, 'status' => 'paid', 'amount' => $b->total, 'paid_at' => now(), 'user_id' => auth()->id(),
                    'cash_shift_id' => $method === 'cash' ? CashDesk::currentShiftId() : null, 'reference' => $b->number, 'note' => 'Spa']);
                $b->update(['charged' => true, 'payment_method' => $method]);
                Activity::log('spa.paid', $b, $b->number.' paid by '.$method.': '.Money::inr($b->total));

                return;
            }
            $res = $b->reservation_id ? Reservation::query()->find($b->reservation_id) : null;
            if (! $res || $res->status !== 'checked_in') {
                throw new RuntimeException('Charging to a room needs a guest who is checked in. Take payment at the counter instead.');
            }
            FolioService::post($res, ['category' => 'spa', 'description' => 'Spa '.$b->number.' - '.$b->treatment?->name, 'quantity' => 1, 'unit_price' => (float) $b->price,
                'tax_rate' => (float) $b->treatment?->gst_rate]);
            $b->update(['charged' => true, 'payment_method' => null]);
            Activity::log('spa.room_charged', $b, $b->number.' charged to room '.$b->room?->number.': '.Money::inr($b->total));
        });
    }
}
