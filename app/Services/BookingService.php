<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Support\Activity;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class BookingService
{
    /**
     * Create a reservation after checking the room type is still free.
     *
     * @param  array  $d  room_type_id, check_in, check_out, adults, children, name, phone, email, addons[id=>qty],
     *                    coupon, payment_mode, special_requests, source, status, room_id, company_id, rate_plan_id, notes
     */
    public static function create(array $d): Reservation
    {
        $type = RoomType::query()->findOrFail($d['room_type_id']);
        $from = Carbon::parse($d['check_in']);
        $to = Carbon::parse($d['check_out']);
        if ($to->lte($from)) {
            throw new RuntimeException('Check-out must be after check-in.');
        }

        return DB::transaction(function () use ($d, $type, $from, $to) {
            $plan = ! empty($d['rate_plan_id']) ? \App\Models\RatePlan::query()->find($d['rate_plan_id']) : null;
            if (! empty($d['rate_plan_id'])) {
                if (! $plan || ! $plan->active) {
                    throw new RuntimeException('That rate plan is not available.');
                }
                if ($plan->company_id && (int) ($d['company_id'] ?? 0) !== (int) $plan->company_id) {
                    throw new RuntimeException('This rate is only for its corporate account.');
                }
                if ($from->diffInDays($to) < $plan->min_nights) {
                    throw new RuntimeException('This rate needs at least '.$plan->min_nights.' nights.');
                }
            }

            $package = null;
            if (! empty($d['package_id'])) {
                $package = \App\Models\Package::query()->where('active', true)->find($d['package_id']);
                if (! $package || ($package->room_type_id && $package->room_type_id !== $type->id)) {
                    throw new RuntimeException('That package is not available for this room type.');
                }
                if ((int) $from->diffInDays($to) !== (int) $package->nights) {
                    throw new RuntimeException('This package is for exactly '.$package->nights.' night(s).');
                }
            }

            $block = ! empty($d['group_block_id']) ? \App\Services\GroupBlockService::checkPickup((int) $d['group_block_id'], $type, $from, $to) : null;
            // A group rate is applied like a fixed-rate plan that is never saved.
            $priced = $plan ?? ($block && $block->rate !== null ? new \App\Models\RatePlan(['fixed_rate' => $block->rate, 'percent_change' => 0]) : null);

            if (empty($d['allow_overbook']) && Availability::countFor($type, $from, $to, null, $block?->id) < 1) {
                throw new RuntimeException('Sorry, this room type has just sold out for those dates.');
            }

            $q = Pricing::quote($type, $from, $to, (int) ($d['adults'] ?? 1), (int) ($d['children'] ?? 0), $d['addons'] ?? [], $d['coupon'] ?? null, $priced, $package ? (float) $package->price : null);

            $guest = null;
            if (! empty($d['guest_id'])) {
                $guest = Guest::query()->find($d['guest_id']);
            }
            if (! $guest && ! empty($d['name'])) {
                $guest = Guest::query()
                    ->when(! empty($d['phone']), fn ($x) => $x->where('phone', $d['phone']))
                    ->when(empty($d['phone']) && ! empty($d['email']), fn ($x) => $x->where('email', $d['email']))
                    ->when(empty($d['phone']) && empty($d['email']), fn ($x) => $x->whereRaw('1=0'))
                    ->first()
                    ?? Guest::create([
                        'name' => $d['name'], 'phone' => $d['phone'] ?? null, 'email' => $d['email'] ?? null,
                        'nationality' => $d['nationality'] ?? 'Indian', 'is_foreign' => (bool) ($d['is_foreign'] ?? false),
                    ]);
            }

            $hotel = \App\Support\Tenant::hotel();
            $mode = $d['payment_mode'] ?? 'pay_at_hotel';
            $total = $q['grand_total'];
            $advance = in_array($mode, ['advance_online'], true) ? round($total * ($hotel->advance_percent ?? 25) / 100, 2) : ($mode === 'online' ? $total : 0);

            $res = Reservation::create([
                'reference' => self::reference(),
                'guest_id' => $guest?->id,
                'room_type_id' => $type->id,
                'room_id' => $d['room_id'] ?? null,
                'company_id' => $d['company_id'] ?? null,
                'rate_plan_id' => $plan?->id,
                'package_id' => $package?->id,
                'group_block_id' => $block?->id,
                'check_in' => $from->toDateString(),
                'check_out' => $to->toDateString(),
                'adults' => (int) ($d['adults'] ?? 1),
                'children' => (int) ($d['children'] ?? 0),
                'status' => $d['status'] ?? ($mode === 'pay_at_hotel' ? 'confirmed' : 'pending'),
                'source' => $d['source'] ?? 'direct',
                'ota_name' => $d['ota_name'] ?? null,
                'ota_reference' => $d['ota_reference'] ?? null,
                'room_total' => $q['room_total'],
                'addons_total' => $q['addons_total'],
                'discount' => $q['discount'],
                'coupon_code' => $q['coupon']?->code,
                'total_amount' => $total,
                'advance_required' => $advance,
                'payment_mode' => $mode,
                'meal_plan' => $d['meal_plan'] ?? $plan?->meal_plan,
                'special_requests' => $d['special_requests'] ?? null,
                'notes' => $d['notes'] ?? null,
                'nightly_rates' => $q['nightly'],
                'created_by' => auth()->id(),
            ]);

            foreach ($q['addons'] as $a) {
                $res->addons()->create([
                    'addon_id' => $a['addon_id'], 'name' => $a['name'], 'quantity' => $a['quantity'],
                    'unit_price' => $a['unit_price'], 'total' => $a['total'], 'gst_rate' => $a['gst_rate'],
                ]);
            }
            if ($q['coupon']) {
                Coupon::query()->whereKey($q['coupon']->id)->increment('used');
            }

            Activity::log('reservation.created', $res, $res->reference.' created ('.$res->source.')');
            Activity::notify('New booking '.$res->reference, ($guest?->name ?? 'Guest').' - '.$from->format('d M').' to '.$to->format('d M'), '/admin/reservations/'.$res->id, 'front_desk');

            if ($res->status === 'confirmed') {
                Messenger::send('booking_confirmation', $res);
            }
            ChannelManager::touch($res);

            return $res;
        });
    }

    public static function cancel(Reservation $res, string $reason = 'Cancelled'): Reservation
    {
        if (in_array($res->status, ['checked_in', 'checked_out', 'cancelled'], true)) {
            throw new RuntimeException('This booking cannot be cancelled now.');
        }
        $res->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason]);
        Activity::log('reservation.cancelled', $res, $res->reference.' cancelled: '.$reason);
        Activity::notify('Cancelled '.$res->reference, $reason, '/admin/reservations/'.$res->id, 'front_desk');
        Messenger::send('cancellation', $res);
        ChannelManager::touch($res);

        return $res;
    }

    public static function reference(): string
    {
        do {
            $ref = 'BK'.strtoupper(Str::random(6));
        } while (Reservation::withoutGlobalScopes()->where('reference', $ref)->exists());

        return $ref;
    }

    /**
     * Change the dates, room or room type of an existing booking and re-price it.
     * Add-ons already on the booking are kept as they are. Throws RuntimeException if it cannot be done.
     */
    public static function reschedule(Reservation $res, Carbon $from, Carbon $to, ?int $roomId = null, ?int $typeId = null): Reservation
    {
        if (! in_array($res->status, ['pending', 'confirmed', 'checked_in'], true)) {
            throw new RuntimeException('This booking can no longer be changed.');
        }
        if ($to->lte($from)) {
            throw new RuntimeException('Check-out must be after check-in.');
        }
        if ($res->status === 'checked_in' && $from->toDateString() !== $res->check_in->toDateString()) {
            throw new RuntimeException('The arrival date of a guest who is already in the hotel cannot change.');
        }

        $room = $roomId ? \App\Models\Room::query()->findOrFail($roomId) : null;
        $type = RoomType::query()->findOrFail($room?->room_type_id ?? $typeId ?? $res->room_type_id);

        if ($room) {
            if (! Availability::freeRooms($type, $from, $to, $res->id)->contains('id', $room->id)) {
                throw new RuntimeException('Room '.$room->number.' is not free for those dates.');
            }
        } elseif ($res->room_id) {
            // Keep the assigned room only if it is still free; otherwise unassign it.
            $keep = Availability::freeRooms($type, $from, $to, $res->id)->contains('id', $res->room_id);
            if (! $keep && $res->status === 'checked_in') {
                throw new RuntimeException('Your room is not free for the extra nights. Move the guest to another room first.');
            }
            $room = $keep ? $res->room : null;
        }
        if (Availability::countFor($type, $from, $to, $res->id, $res->group_block_id) < 1) {
            throw new RuntimeException('No rooms of that type are free for those dates.');
        }

        $package = $res->package_id ? \App\Models\Package::query()->find($res->package_id) : null;
        if ($package && (int) $from->diffInDays($to) !== (int) $package->nights) {
            throw new RuntimeException('A package stay is for exactly '.$package->nights.' night(s). Cancel it and make a normal booking to change the length.');
        }
        $block = $res->group_block_id ? \App\Models\GroupBlock::query()->find($res->group_block_id) : null;
        $priced = $res->ratePlan ?? ($block && $block->rate !== null ? new \App\Models\RatePlan(['fixed_rate' => $block->rate, 'percent_change' => 0]) : null);
        $q = Pricing::quote($type, $from, $to, $res->adults, $res->children, [], $res->coupon_code, $priced, $package ? (float) $package->price : null);
        $addons = $res->addons;
        $extra = (float) $addons->sum('total') + (float) $addons->sum(fn ($a) => $a->total * $a->gst_rate / 100);
        $res->update([
            'room_type_id' => $type->id, 'room_id' => $room?->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(),
            'room_total' => $q['room_total'], 'discount' => $q['discount'], 'nightly_rates' => $q['nightly'],
            'total_amount' => round($q['grand_total'] + $extra, 2),
        ]);
        Activity::log('reservation.rescheduled', $res, $res->reference.' now '.$from->format('d M').' to '.$to->format('d M').($room ? ', room '.$room->number : ''));
        ChannelManager::touch($res);

        return $res->fresh();
    }
}
