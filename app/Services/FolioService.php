<?php

namespace App\Services;

use App\Models\FolioItem;
use App\Models\NightAudit;
use App\Models\Reservation;
use App\Support\Activity;
use Carbon\Carbon;
use RuntimeException;

/**
 * The folio is the running bill. Room nights and add-ons come from the booking itself;
 * everything charged afterwards (restaurant, minibar, laundry, spa...) is a folio item.
 * Charges can be voided with a reason but never deleted, and a day closed by night audit is locked.
 */
class FolioService
{
    /** The day charges are posted to: the day after the last night audit, or today if none has run. */
    public static function businessDate(): Carbon
    {
        $last = NightAudit::query()->max('business_date');

        return $last ? Carbon::parse($last)->addDay() : today();
    }

    public static function isLocked(Carbon $date): bool
    {
        return NightAudit::query()->where('locked', true)->whereDate('business_date', '>=', $date->toDateString())->exists();
    }

    public static function post(Reservation $res, array $d): FolioItem
    {
        if (! in_array($res->status, ['checked_in'], true)) {
            throw new RuntimeException('Charges can only be posted to a guest who is checked in.');
        }
        $date = isset($d['posted_on']) ? Carbon::parse($d['posted_on']) : self::businessDate();
        if (self::isLocked($date)) {
            throw new RuntimeException('That day is closed by night audit. Post the charge to '.self::businessDate()->format('d M').' instead.');
        }
        $split = (int) ($d['split_no'] ?? 1);
        if ($res->invoices()->where('status', 'issued')->where('split_no', $split)->exists()) {
            throw new RuntimeException('Bill '.$split.' already has an invoice. Void that invoice first to add charges.');
        }
        $qty = max(1, (int) ($d['quantity'] ?? 1));
        $unit = round((float) $d['unit_price'], 2);
        $amount = round($qty * $unit, 2);
        $rate = (float) ($d['tax_rate'] ?? config('hotel.folio_gst.'.$d['category'], 18));
        $tax = Gst::tax($amount, $rate);

        $item = FolioItem::create([
            'reservation_id' => $res->id, 'order_id' => $d['order_id'] ?? null, 'category' => $d['category'], 'description' => $d['description'],
            'quantity' => $qty, 'unit_price' => $unit, 'amount' => $amount, 'tax_rate' => $rate, 'tax_amount' => $tax,
            'total' => round($amount + $tax, 2), 'posted_on' => $date->toDateString(), 'split_no' => $split, 'posted_by' => auth()->id(),
        ]);
        Activity::log('folio.posted', $item, $d['description'].' '.\App\Support\Money::inr($item->total).' to '.$res->reference);

        return $item;
    }

    public static function void(FolioItem $item, string $reason): void
    {
        if ($item->voided) {
            return;
        }
        if (self::isLocked($item->posted_on)) {
            throw new RuntimeException('That day is closed by night audit, so the charge cannot be voided.');
        }
        if ($item->invoice_id && $item->invoice?->status === 'issued') {
            throw new RuntimeException('This charge is on an issued invoice. Void the invoice first.');
        }
        $item->update(['voided' => true, 'void_reason' => $reason]);
        Activity::log('folio.voided', $item, 'Voided '.$item->description.' '.\App\Support\Money::inr($item->total).': '.$reason);
    }

    /** Bill numbers in use on this booking (always includes the one carrying the room). */
    public static function splits(Reservation $res): array
    {
        $s = $res->folioItems()->where('voided', false)->pluck('split_no')->push($res->room_split_no ?: 1)->unique()->sort()->values()->all();

        return $s;
    }

    /** Invoice lines for one bill: the room and add-ons if this bill carries them, plus its folio items. */
    public static function linesForSplit(Reservation $res, int $split = 1): array
    {
        $lines = [];
        if (($res->room_split_no ?: 1) === $split) {
            $lines = InvoiceService::reservationLines($res);
        }
        foreach ($res->folioItems()->where('voided', false)->where('split_no', $split)->orderBy('posted_on')->get() as $i) {
            $lines[] = [
                'desc' => $i->description.' ('.$i->posted_on->format('d M').')', 'sac' => config('hotel.sac.'.$i->category, config('hotel.sac.other')),
                'qty' => $i->quantity, 'unit' => (float) $i->unit_price, 'taxable' => (float) $i->amount, 'gst_rate' => (float) $i->tax_rate, 'tax' => (float) $i->tax_amount,
                'folio_item_id' => $i->id,
            ];
        }

        return $lines;
    }

    /** Issue one invoice per bill that has anything on it and does not have an invoice yet. */
    public static function issueAll(Reservation $res): array
    {
        $out = [];
        foreach (self::splits($res) as $split) {
            if ($res->invoices()->where('status', 'issued')->where('split_no', $split)->exists()) {
                continue;
            }
            $lines = self::linesForSplit($res, $split);
            if (! $lines) {
                continue;
            }
            $inv = InvoiceService::issue($res, $lines, $split);
            \App\Models\FolioItem::query()->whereIn('id', collect($lines)->pluck('folio_item_id')->filter())->update(['invoice_id' => $inv->id]);
            $out[] = $inv;
        }

        return $out;
    }
}
