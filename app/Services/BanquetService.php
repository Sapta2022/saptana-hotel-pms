<?php

namespace App\Services;

use App\Models\BanquetEvent;
use App\Models\BanquetEventLine;
use App\Models\Payment;
use App\Support\Activity;
use App\Support\CashDesk;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Banquets and events: hall bookings with a quote (hall rent + plates x rate + extras), advances, confirmation and a GST invoice.
 * enquiry -> tentative -> confirmed -> completed (or cancelled). Tentative and confirmed events hold the hall; an enquiry does not.
 */
class BanquetService
{
    public const STATUSES = ['enquiry' => 'Enquiry', 'tentative' => 'Tentative (hall held)', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    public const HOLDING = ['tentative', 'confirmed'];

    /** The booking that already holds this hall at an overlapping time on the same day, if any. */
    public static function conflict(int $hallId, string $date, string $start, string $end, ?int $exceptId = null): ?BanquetEvent
    {
        return BanquetEvent::query()->where('hall_id', $hallId)->whereDate('event_date', $date)->whereIn('status', self::HOLDING)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->get()->first(fn ($e) => self::overlaps($start, $end, $e->start_time, $e->end_time));
    }

    /** Times are HH:MM; an event ending before it starts runs past midnight. */
    private static function overlaps(string $s1, string $e1, string $s2, string $e2): bool
    {
        $m = fn ($t) => ((int) substr($t, 0, 2)) * 60 + (int) substr($t, 3, 2);
        [$a1, $b1, $a2, $b2] = [$m($s1), $m($e1), $m($s2), $m($e2)];
        $b1 = $b1 <= $a1 ? $b1 + 1440 : $b1;
        $b2 = $b2 <= $a2 ? $b2 + 1440 : $b2;

        return $a1 < $b2 && $a2 < $b1;
    }

    /** Invoice lines: hall rent, plates, then the extras. Same shape as a room invoice line. */
    public static function lines(BanquetEvent $e): array
    {
        $out = [];
        if ((float) $e->hall_rent > 0) {
            $out[] = ['desc' => 'Hall rent - '.($e->hall?->name ?? 'Banquet hall'), 'sac' => '997212', 'qty' => 1, 'unit' => (float) $e->hall_rent, 'taxable' => (float) $e->hall_rent,
                'gst_rate' => (float) $e->hall_gst, 'tax' => Gst::tax((float) $e->hall_rent, (float) $e->hall_gst)];
        }
        if ((float) $e->plate_rate > 0 && $e->guests > 0) {
            $amt = round((float) $e->plate_rate * $e->guests, 2);
            $out[] = ['desc' => 'Catering - '.$e->guests.' plates', 'sac' => '996334', 'qty' => $e->guests, 'unit' => (float) $e->plate_rate, 'taxable' => $amt,
                'gst_rate' => (float) $e->food_gst, 'tax' => Gst::tax($amt, (float) $e->food_gst)];
        }
        foreach ($e->lines()->get() as $l) {
            $out[] = ['desc' => $l->description, 'sac' => '999799', 'qty' => (float) $l->quantity, 'unit' => (float) $l->unit_price, 'taxable' => (float) $l->total,
                'gst_rate' => (float) $l->gst_rate, 'tax' => Gst::tax((float) $l->total, (float) $l->gst_rate)];
        }

        return $out;
    }

    private static function retotal(BanquetEvent $e): void
    {
        $lines = self::lines($e->refresh());
        [, $taxable, $tax, $grand] = InvoiceService::totals($lines);
        $e->update(['subtotal' => $taxable, 'tax_total' => $tax, 'total' => $grand]);
    }

    /**
     * @param  array  $d  hall_id, type, client_*, event_date, start_time, end_time, guests, hall_rent, plate_rate, hall_gst, food_gst, notes
     * @param  array  $extra  list of [description, quantity, unit_price, gst_rate]
     */
    public static function save(?BanquetEvent $e, array $d, array $extra = []): BanquetEvent
    {
        if ($e && $e->invoice_no) {
            throw new RuntimeException('An invoice has been issued for '.$e->number.', so it can no longer be changed.');
        }
        if ($e && in_array($e->status, ['completed', 'cancelled'], true)) {
            throw new RuntimeException($e->number.' is '.$e->status.' and cannot be edited.');
        }
        if ($e && in_array($e->status, self::HOLDING, true) && ! empty($d['hall_id']) && ! empty($d['start_time']) && ! empty($d['end_time'])) {
            if ($c = self::conflict((int) $d['hall_id'], (string) $d['event_date'], $d['start_time'], $d['end_time'], $e?->id)) {
                throw new RuntimeException('The hall is already held for '.$c->client_name.' ('.$c->number.') from '.$c->start_time.' to '.$c->end_time.'.');
            }
        }

        return DB::transaction(function () use ($e, $d, $extra) {
            $fields = collect($d)->only(['hall_id', 'type', 'client_name', 'client_phone', 'client_email', 'client_gstin', 'client_address', 'event_date', 'start_time', 'end_time', 'guests', 'hall_rent', 'plate_rate', 'hall_gst', 'food_gst', 'notes'])->all();
            $fields['hall_gst'] = $fields['hall_gst'] ?? config('hotel.banquet_gst.hall', 18);
            $fields['food_gst'] = $fields['food_gst'] ?? config('hotel.banquet_gst.food', 18);
            if ($e) {
                $e->update($fields);
                $e->lines()->delete();
            } else {
                $seq = (int) BanquetEvent::query()->lockForUpdate()->max('seq') + 1;
                $e = BanquetEvent::create($fields + ['number' => config('hotel.banquet_prefix', 'BQ').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), 'seq' => $seq, 'status' => 'enquiry', 'created_by' => auth()->id()]);
                Activity::log('banquet.created', $e, $e->number.' enquiry from '.$e->client_name);
            }
            foreach ($extra as $l) {
                $qty = (float) ($l['quantity'] ?? 0);
                $unit = (float) ($l['unit_price'] ?? 0);
                if (trim((string) ($l['description'] ?? '')) === '' || $qty <= 0) {
                    continue;
                }
                BanquetEventLine::create(['banquet_event_id' => $e->id, 'description' => $l['description'], 'quantity' => $qty, 'unit_price' => $unit,
                    'gst_rate' => (float) ($l['gst_rate'] ?? 18), 'total' => round($qty * $unit, 2)]);
            }
            self::retotal($e);

            return $e->refresh();
        });
    }

    public static function setStatus(BanquetEvent $e, string $to): void
    {
        $allowed = ['tentative' => ['enquiry'], 'confirmed' => ['enquiry', 'tentative'], 'completed' => ['confirmed'], 'cancelled' => ['enquiry', 'tentative', 'confirmed']];
        if (! isset($allowed[$to]) || ! in_array($e->status, $allowed[$to], true)) {
            throw new RuntimeException($e->number.' is '.$e->status.', so it cannot be marked '.$to.'.');
        }
        if (in_array($to, self::HOLDING, true)) {
            if (! $e->hall_id) {
                throw new RuntimeException('Choose a hall before holding or confirming the event.');
            }
            if ($c = self::conflict($e->hall_id, $e->event_date->toDateString(), $e->start_time, $e->end_time, $e->id)) {
                throw new RuntimeException('The hall is already held for '.$c->client_name.' ('.$c->number.') from '.$c->start_time.' to '.$c->end_time.'.');
            }
        }
        if ($to === 'confirmed' && (float) $e->total <= 0) {
            throw new RuntimeException('Add the hall rent or plate rate first, so the quote has a value.');
        }
        if ($to === 'completed' && $e->event_date->isFuture()) {
            throw new RuntimeException('The event is on '.$e->event_date->format('d M Y').'. Complete it on or after that day.');
        }
        $e->update(['status' => $to]);
        Activity::log('banquet.'.$to, $e, $e->number.' marked '.$to);
    }

    /** An advance before the event, a payment after it. Cash goes onto the user's open cash shift. */
    public static function receive(BanquetEvent $e, float $amount, string $method, ?string $reference = null, ?string $note = null): Payment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter an amount.');
        }
        if ($e->status === 'cancelled') {
            throw new RuntimeException($e->number.' is cancelled. Refund what was received instead.');
        }
        if ($amount > $e->balance() + 0.001) {
            throw new RuntimeException('The balance is only '.Money::inr($e->balance()).'.');
        }
        $p = Payment::create(['banquet_event_id' => $e->id, 'type' => $e->status === 'completed' ? 'payment' : 'advance', 'method' => $method, 'status' => 'paid', 'amount' => $amount, 'paid_at' => now(),
            'user_id' => auth()->id(), 'cash_shift_id' => $method === 'cash' ? CashDesk::currentShiftId() : null, 'reference' => $reference ?: $e->number, 'note' => $note ?: 'Banquet '.$e->number]);
        Activity::log('banquet.paid', $e, $e->number.' received '.Money::inr($amount).' by '.$method);

        return $p;
    }

    public static function refund(BanquetEvent $e, float $amount, string $method, ?string $note = null): Payment
    {
        $amount = round($amount, 2);
        if ($amount <= 0 || $amount > $e->paid() + 0.001) {
            throw new RuntimeException('You can refund up to '.Money::inr($e->paid()).'.');
        }
        $p = Payment::create(['banquet_event_id' => $e->id, 'type' => 'refund', 'method' => $method, 'status' => 'paid', 'amount' => $amount, 'paid_at' => now(),
            'user_id' => auth()->id(), 'cash_shift_id' => $method === 'cash' ? CashDesk::currentShiftId() : null, 'reference' => $e->number, 'note' => $note ?: 'Banquet refund '.$e->number]);
        Activity::log('banquet.refunded', $e, $e->number.' refunded '.Money::inr($amount));

        return $p;
    }

    /** Numbered in order per hotel and financial year. Only a confirmed or completed event can be invoiced, and the quote is then frozen. */
    public static function invoice(BanquetEvent $e): void
    {
        if ($e->invoice_no) {
            throw new RuntimeException('Invoice '.$e->invoice_no.' was already issued.');
        }
        if (! in_array($e->status, ['confirmed', 'completed'], true)) {
            throw new RuntimeException('Confirm the event before invoicing it.');
        }
        DB::transaction(function () use ($e) {
            $fy = Gst::finYear(today());
            $prefix = config('hotel.banquet_prefix', 'BQ').'/'.$fy.'/';
            $n = BanquetEvent::query()->lockForUpdate()->where('invoice_no', 'like', $prefix.'%')->count() + 1;
            $e->update(['invoice_no' => $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'invoiced_on' => today()]);
            Activity::log('banquet.invoiced', $e, $e->number.' invoice '.$e->invoice_no.' for '.Money::inr($e->total));
        });
    }
}
