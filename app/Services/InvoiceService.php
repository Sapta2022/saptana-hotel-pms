<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceSequence;
use App\Models\Reservation;
use App\Support\Activity;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * GST tax invoices. Numbers run in order per hotel and financial year and are never reused:
 * a wrong invoice is voided with a reason, not deleted.
 */
class InvoiceService
{
    public const SAC_ROOM = '9963';

    /** Billable lines for the room and the add-ons chosen at booking. */
    public static function reservationLines(Reservation $res): array
    {
        $res->loadMissing(['roomType', 'addons']);
        $lines = [];
        $groups = collect($res->nightly_rates ?? [])->groupBy(fn ($n) => number_format($n['net'] ?? $n['rate'], 2).'|'.($n['gst_rate'] ?? 0));
        foreach ($groups as $rows) {
            $first = $rows->first();
            $net = (float) ($first['net'] ?? $first['rate']);
            $qty = $rows->count();
            $rate = (float) ($first['gst_rate'] ?? 0);
            $taxable = round($net * $qty, 2);
            $lines[] = [
                'desc' => 'Room tariff - '.$res->roomType->name.' ('.$qty.' night'.($qty > 1 ? 's' : '').')',
                'sac' => self::SAC_ROOM, 'qty' => $qty, 'unit' => $net, 'taxable' => $taxable, 'gst_rate' => $rate, 'tax' => Gst::tax($taxable, $rate),
            ];
        }
        foreach ($res->addons as $a) {
            $lines[] = [
                'desc' => $a->name, 'sac' => self::SAC_ROOM, 'qty' => $a->quantity, 'unit' => (float) $a->unit_price,
                'taxable' => (float) $a->total, 'gst_rate' => (float) $a->gst_rate, 'tax' => Gst::tax((float) $a->total, (float) $a->gst_rate),
            ];
        }

        return $lines;
    }

    /** @return array{0: array, 1: float, 2: float, 3: float} breakup rows, taxable, tax, grand */
    public static function totals(array $lines): array
    {
        $by = [];
        foreach ($lines as $l) {
            $k = (string) $l['gst_rate'];
            $by[$k]['rate'] = (float) $l['gst_rate'];
            $by[$k]['taxable'] = ($by[$k]['taxable'] ?? 0) + $l['taxable'];
            $by[$k]['tax'] = ($by[$k]['tax'] ?? 0) + $l['tax'];
        }
        ksort($by);
        $rows = [];
        foreach ($by as $b) {
            [$cgst, $sgst] = Gst::halves(round($b['tax'], 2));
            $rows[] = ['rate' => $b['rate'], 'taxable' => round($b['taxable'], 2), 'cgst' => $cgst, 'sgst' => $sgst];
        }
        $taxable = round(array_sum(array_column($lines, 'taxable')), 2);
        $tax = round(array_sum(array_column($rows, 'cgst')) + array_sum(array_column($rows, 'sgst')), 2);

        return [$rows, $taxable, $tax, round($taxable + $tax, 2)];
    }

    public static function issue(Reservation $res, ?array $lines = null, int $split = 1, array $billTo = []): Invoice
    {
        $res->loadMissing(['guest', 'company']);
        if (Invoice::query()->where('reservation_id', $res->id)->where('split_no', $split)->where('status', 'issued')->exists()) {
            throw new RuntimeException('An invoice already exists for this bill. Void it first if it needs to be re-issued.');
        }
        $lines ??= FolioService::linesForSplit($res, $split);
        if (! $lines) {
            throw new RuntimeException('There is nothing to bill yet.');
        }
        [$breakup, $taxable, $tax, $grand] = self::totals($lines);

        $co = isset($billTo['company_id']) ? \App\Models\Company::query()->find($billTo['company_id']) : $res->company;
        $name = $billTo['name'] ?? $co?->name ?? $res->guest?->name ?? 'Guest';
        $gstin = $billTo['gstin'] ?? $co?->gstin;
        $address = $billTo['address'] ?? $co?->address ?? $res->guest?->address;

        $companyId = $billTo['company_id'] ?? $res->company_id;

        return DB::transaction(function () use ($res, $lines, $split, $breakup, $taxable, $tax, $grand, $name, $gstin, $address, $companyId) {
            $today = today();
            $fy = Gst::finYear($today);
            $seq = InvoiceSequence::query()->where('fin_year', $fy)->lockForUpdate()->first()
                ?? InvoiceSequence::create(['fin_year' => $fy, 'last_number' => 0]);
            $seq->increment('last_number');
            $number = config('hotel.invoice_prefix', 'INV').'/'.$fy.'/'.str_pad((string) $seq->fresh()->last_number, 5, '0', STR_PAD_LEFT);

            $inv = Invoice::create([
                'number' => $number, 'reservation_id' => $res->id, 'guest_id' => $res->guest_id, 'company_id' => $companyId,
                'split_no' => $split, 'bill_to_name' => $name, 'bill_to_gstin' => $gstin ?: null, 'bill_to_address' => $address,
                'issued_on' => $today->toDateString(), 'taxable_total' => $taxable, 'tax_total' => $tax, 'grand_total' => $grand,
                'lines' => $lines, 'tax_breakup' => $breakup, 'status' => 'issued',
            ]);
            Activity::log('invoice.issued', $inv, 'Invoice '.$number.' issued for '.$res->reference);

            return $inv;
        });
    }

    public static function void(Invoice $inv, string $reason): void
    {
        if ($inv->status === 'void') {
            return;
        }
        $inv->update(['status' => 'void', 'void_reason' => $reason]);
        Activity::log('invoice.void', $inv, 'Invoice '.$inv->number.' voided: '.$reason);
    }
}
