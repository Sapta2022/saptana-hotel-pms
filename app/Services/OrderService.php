<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Support\Activity;
use App\Support\CashDesk;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Restaurant and room-service orders.
 * open -> (items added) -> sent to kitchen (KOT) -> ready -> served -> billed (to the room folio, or paid at the table).
 */
class OrderService
{
    public const TYPES = ['dine_in' => 'Dine in', 'room_service' => 'Room service', 'takeaway' => 'Takeaway'];

    public const LIVE = ['open', 'sent', 'ready', 'served'];

    public static function open(array $d): Order
    {
        $type = $d['type'] ?? 'dine_in';
        $res = null;
        $room = null;
        if ($type === 'room_service') {
            $room = Room::query()->find($d['room_id'] ?? 0);
            $res = $room ? Reservation::query()->where('room_id', $room->id)->where('status', 'checked_in')->first() : null;
            if (! $room || ! $res) {
                throw new RuntimeException('Room service needs a room with a guest checked in.');
            }
        }

        return DB::transaction(function () use ($d, $type, $res, $room) {
            $seq = (int) Order::query()->lockForUpdate()->max('seq') + 1;
            $o = Order::create([
                'number' => 'R-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT), 'seq' => $seq, 'type' => $type, 'table_label' => $d['table_label'] ?? null,
                'room_id' => $room?->id, 'reservation_id' => $res?->id, 'status' => 'open', 'notes' => $d['notes'] ?? null, 'created_by' => auth()->id(),
            ]);
            Activity::log('order.opened', $o, $o->number.' opened ('.self::TYPES[$type].($room ? ', room '.$room->number : '').')');

            return $o;
        });
    }

    private static function assertLive(Order $o): void
    {
        if (! in_array($o->status, self::LIVE, true)) {
            throw new RuntimeException('Order '.$o->number.' is '.$o->status.' and cannot be changed.');
        }
    }

    public static function addItem(Order $o, MenuItem $item, int $qty = 1, ?string $note = null): OrderItem
    {
        self::assertLive($o);
        if (! $item->available) {
            throw new RuntimeException($item->name.' is not available right now.');
        }
        $qty = max(1, min(99, $qty));
        $line = OrderItem::create([
            'order_id' => $o->id, 'menu_item_id' => $item->id, 'name' => $item->name, 'quantity' => $qty, 'unit_price' => $item->price,
            'gst_rate' => $item->gst_rate, 'total' => round($qty * (float) $item->price, 2), 'note' => $note,
        ]);
        self::recalc($o);

        return $line;
    }

    /** Only items not yet sent to the kitchen can be removed; after that, cancel the order (manager). */
    public static function removeItem(Order $o, OrderItem $line): void
    {
        self::assertLive($o);
        if ($line->order_id !== $o->id) {
            throw new RuntimeException('That item is not on this order.');
        }
        if ($line->sent_at) {
            throw new RuntimeException($line->name.' is already with the kitchen. Ask a manager to cancel the order if it must be stopped.');
        }
        $line->delete();
        self::recalc($o);
    }

    public static function recalc(Order $o): void
    {
        $lines = $o->items()->get();
        $sub = round($lines->sum('total'), 2);
        $tax = round($lines->sum(fn ($l) => Gst::tax((float) $l->total, (float) $l->gst_rate)), 2);
        $o->update(['subtotal' => $sub, 'tax_total' => $tax, 'total' => round($sub + $tax, 2)]);
    }

    /** Sends the items not yet on a KOT; returns them so they can be printed. */
    public static function send(Order $o)
    {
        self::assertLive($o);
        $new = $o->items()->whereNull('sent_at')->get();
        if ($new->isEmpty()) {
            throw new RuntimeException('Nothing new to send to the kitchen.');
        }
        OrderItem::query()->whereIn('id', $new->pluck('id'))->update(['sent_at' => now()]);
        $o->update(['status' => 'sent']);
        Activity::notify('New kitchen order '.$o->number, ($o->room ? 'Room '.$o->room->number : ($o->table_label ?: self::TYPES[$o->type])).' - '.$new->sum('quantity').' item(s)', '/admin/pos/kitchen', 'kitchen');
        Activity::log('order.sent', $o, $o->number.' sent to kitchen');

        return $new;
    }

    public static function advance(Order $o, string $to): void
    {
        $from = ['ready' => ['sent'], 'served' => ['sent', 'ready']][$to] ?? throw new RuntimeException('Unknown step.');
        if (! in_array($o->status, $from, true)) {
            throw new RuntimeException('Order '.$o->number.' is '.$o->status.', so it cannot be marked '.$to.'.');
        }
        $o->update(['status' => $to]);
        if ($to === 'ready' && $o->type === 'room_service') {
            Activity::notify('Room service ready', $o->number.' for room '.$o->room?->number, '/admin/pos', 'front_desk');
        }
    }

    /**
     * Bill the order. With no payment method it is charged to the guest's room (folio, one line per GST rate).
     * With a method (cash, upi, card) it is paid now at the table.
     */
    public static function bill(Order $o, ?string $method = null): Order
    {
        self::assertLive($o);
        if ($o->items()->count() === 0) {
            throw new RuntimeException('There is nothing on this order.');
        }
        if ($o->items()->whereNull('sent_at')->exists()) {
            throw new RuntimeException('Some items were never sent to the kitchen. Send them (or remove them) before billing.');
        }

        return DB::transaction(function () use ($o, $method) {
            if ($method) {
                Payment::create(['order_id' => $o->id, 'type' => 'payment', 'method' => $method, 'status' => 'paid', 'amount' => $o->total,
                    'paid_at' => now(), 'user_id' => auth()->id(), 'cash_shift_id' => $method === 'cash' ? CashDesk::currentShiftId() : null, 'reference' => $o->number, 'note' => 'Restaurant bill']);
                $o->update(['status' => 'billed', 'billed_at' => now(), 'payment_method' => $method]);
                Activity::log('order.paid', $o, $o->number.' paid by '.$method.': '.Money::inr($o->total));

                return $o;
            }
            $res = $o->reservation_id ? Reservation::query()->find($o->reservation_id) : null;
            if (! $res || $res->status !== 'checked_in') {
                throw new RuntimeException('Charge to room needs a guest who is checked in. Take payment at the table instead.');
            }
            foreach ($o->items()->get()->groupBy(fn ($l) => (string) (float) $l->gst_rate) as $rate => $lines) {
                FolioService::post($res, [
                    'category' => 'restaurant', 'description' => 'Restaurant '.$o->number.($rate > 0 ? ' (GST '.$rate.'%)' : ''), 'quantity' => 1,
                    'unit_price' => round($lines->sum('total'), 2), 'tax_rate' => (float) $rate, 'order_id' => $o->id,
                ]);
            }
            $o->update(['status' => 'billed', 'billed_at' => now(), 'payment_method' => null]);
            Activity::log('order.room_charged', $o, $o->number.' charged to room '.$o->room?->number.': '.Money::inr($o->total));

            return $o;
        });
    }

    public static function cancel(Order $o, string $reason): void
    {
        self::assertLive($o);
        $sent = $o->items()->whereNotNull('sent_at')->exists();
        if ($sent && ! auth()->user()?->hasRole('manager')) {
            throw new RuntimeException('Food is already being made. Only a manager can cancel this order.');
        }
        $o->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
        Activity::log('order.cancelled', $o, $o->number.' cancelled: '.$reason);
        if ($sent) {
            Activity::notify('Order cancelled', $o->number.': '.$reason, '/admin/pos/kitchen', 'kitchen');
        }
    }

    /** Takes a billed order back off the room (for example a wrong room): voids the folio lines and reopens the order. */
    public static function reverseRoomCharge(Order $o, string $reason): void
    {
        if ($o->status !== 'billed' || $o->payment_method) {
            throw new RuntimeException('Only an order charged to a room can be reversed.');
        }
        foreach (\App\Models\FolioItem::query()->where('order_id', $o->id)->where('voided', false)->get() as $f) {
            FolioService::void($f, 'Order '.$o->number.' reversed: '.$reason);
        }
        $o->update(['status' => 'served', 'billed_at' => null]);
        Activity::log('order.reversed', $o, $o->number.' taken off the room: '.$reason);
    }
}
