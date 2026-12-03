<?php

namespace App\Services;

use App\Models\LaundryOrder;
use App\Models\LaundryOrderItem;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\ServiceItem;
use App\Support\Activity;
use App\Support\CashDesk;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Laundry: guest clothes (charged to the room or paid at the counter), outside customers, and the hotel's own linen.
 * received -> washing -> ready -> delivered. Price list = the "laundry" group in Minibar, laundry & spa prices.
 */
class LaundryService
{
    public const KINDS = ['guest' => 'In-house guest', 'walk_in' => 'Outside customer', 'hotel' => 'Hotel linen (no charge)'];

    public const STATUSES = ['received' => 'Received', 'washing' => 'Washing', 'ready' => 'Ready', 'delivered' => 'Delivered'];

    /**
     * @param  array  $d  kind, room_id (guest), customer_name, customer_phone, service, notes
     * @param  array  $qty  price-list item id => quantity (hotel linen: free-text lines in $d['linen'] as name => qty)
     */
    public static function create(array $d, array $qty): LaundryOrder
    {
        $kind = $d['kind'] ?? 'guest';
        $service = $d['service'] ?? 'regular';
        $res = null;
        $room = null;
        if ($kind === 'guest') {
            $room = Room::query()->find($d['room_id'] ?? 0);
            $res = $room ? Reservation::query()->where('room_id', $room->id)->where('status', 'checked_in')->first() : null;
            if (! $room || ! $res) {
                throw new RuntimeException('Pick a room with a guest checked in.');
            }
        } elseif ($kind === 'walk_in' && blank($d['customer_name'] ?? null)) {
            throw new RuntimeException('Enter the customer\'s name.');
        }

        $lines = [];
        $items = ServiceItem::query()->where('category', 'laundry')->where('active', true)->get()->keyBy('id');
        foreach ($qty as $id => $q) {
            $q = (int) $q;
            if ($q > 0 && ($it = $items[$id] ?? null)) {
                $lines[] = ['name' => $it->name, 'quantity' => $q, 'unit_price' => $kind === 'hotel' ? 0 : (float) $it->price, 'gst_rate' => (float) $it->gst_rate];
            }
        }
        foreach (($d['linen'] ?? []) as $name => $q) {
            if ((int) $q > 0 && $kind === 'hotel') {
                $lines[] = ['name' => (string) $name, 'quantity' => (int) $q, 'unit_price' => 0, 'gst_rate' => 0];
            }
        }
        if (! $lines) {
            throw new RuntimeException('Add at least one item.');
        }
        $uplift = $service === 'express' && $kind !== 'hotel' ? 1 + (float) config('hotel.laundry_express_percent') / 100 : 1;

        return DB::transaction(function () use ($d, $kind, $service, $res, $room, $lines, $uplift) {
            $seq = (int) LaundryOrder::query()->lockForUpdate()->max('seq') + 1;
            $o = LaundryOrder::create([
                'number' => 'L-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT), 'seq' => $seq, 'kind' => $kind, 'reservation_id' => $res?->id, 'room_id' => $room?->id,
                'customer_name' => $kind === 'guest' ? $res->guest?->name : ($d['customer_name'] ?? null), 'customer_phone' => $d['customer_phone'] ?? null,
                'service' => $service, 'status' => 'received', 'due_at' => $service === 'express' ? now()->addHours(6) : now()->addDay(),
                'notes' => $d['notes'] ?? null, 'created_by' => auth()->id(),
            ]);
            $sub = 0.0;
            $tax = 0.0;
            foreach ($lines as $l) {
                $price = round($l['unit_price'] * $uplift, 2);
                $total = round($l['quantity'] * $price, 2);
                LaundryOrderItem::create(['laundry_order_id' => $o->id, 'name' => $l['name'], 'quantity' => $l['quantity'], 'unit_price' => $price, 'gst_rate' => $l['gst_rate'], 'total' => $total]);
                $sub += $total;
                $tax += Gst::tax($total, $l['gst_rate']);
            }
            $o->update(['subtotal' => round($sub, 2), 'tax_total' => round($tax, 2), 'total' => round($sub + $tax, 2), 'charged' => $kind === 'hotel']);
            Activity::log('laundry.received', $o, $o->number.' received ('.self::KINDS[$kind].')');

            return $o;
        });
    }

    public static function advance(LaundryOrder $o, string $to): void
    {
        $from = ['washing' => ['received'], 'ready' => ['washing', 'received'], 'delivered' => ['ready']][$to] ?? throw new RuntimeException('Unknown step.');
        if (! in_array($o->status, $from, true)) {
            throw new RuntimeException($o->number.' is '.$o->status.', so it cannot be marked '.$to.'.');
        }
        if ($to === 'delivered' && $o->kind !== 'hotel' && ! $o->charged) {
            throw new RuntimeException('Charge it first (to the room or take payment), then mark it delivered.');
        }
        $o->update(['status' => $to, 'delivered_at' => $to === 'delivered' ? now() : null, 'assigned_to' => $o->assigned_to ?? auth()->id()]);
        if ($to === 'ready' && $o->kind === 'guest') {
            Activity::notify('Laundry ready', $o->number.' for room '.$o->room?->number, '/admin/laundry', 'front_desk');
        }
    }

    /** With no method the bill goes on the guest's room; with cash, upi or card it is paid at the counter. */
    public static function charge(LaundryOrder $o, ?string $method = null): void
    {
        if ($o->charged || $o->kind === 'hotel') {
            throw new RuntimeException('Nothing to charge on this order.');
        }
        if ($o->status === 'cancelled') {
            throw new RuntimeException('This order is cancelled.');
        }
        DB::transaction(function () use ($o, $method) {
            if ($method) {
                Payment::create(['laundry_order_id' => $o->id, 'type' => 'payment', 'method' => $method, 'status' => 'paid', 'amount' => $o->total, 'paid_at' => now(),
                    'user_id' => auth()->id(), 'cash_shift_id' => $method === 'cash' ? CashDesk::currentShiftId() : null, 'reference' => $o->number, 'note' => 'Laundry']);
                $o->update(['charged' => true, 'payment_method' => $method]);
                Activity::log('laundry.paid', $o, $o->number.' paid by '.$method.': '.Money::inr($o->total));

                return;
            }
            $res = $o->reservation_id ? Reservation::query()->find($o->reservation_id) : null;
            if (! $res || $res->status !== 'checked_in') {
                throw new RuntimeException('Charging to a room needs a guest who is checked in. Take payment at the counter instead.');
            }
            foreach ($o->items()->get()->groupBy(fn ($l) => (string) (float) $l->gst_rate) as $rate => $lines) {
                FolioService::post($res, ['category' => 'laundry', 'description' => 'Laundry '.$o->number.($rate > 0 ? ' (GST '.$rate.'%)' : ''), 'quantity' => 1,
                    'unit_price' => round($lines->sum('total'), 2), 'tax_rate' => (float) $rate]);
            }
            $o->update(['charged' => true, 'payment_method' => null]);
            Activity::log('laundry.room_charged', $o, $o->number.' charged to room '.$o->room?->number.': '.Money::inr($o->total));
        });
    }

    public static function cancel(LaundryOrder $o): void
    {
        if ($o->charged && $o->kind !== 'hotel') {
            throw new RuntimeException('Already charged. Ask a manager to reverse the bill first.');
        }
        if (in_array($o->status, ['delivered', 'cancelled'], true)) {
            throw new RuntimeException($o->number.' is '.$o->status.'.');
        }
        $o->update(['status' => 'cancelled']);
        Activity::log('laundry.cancelled', $o, $o->number.' cancelled');
    }
}
