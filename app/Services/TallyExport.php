<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Tenant;
use Carbon\Carbon;
use XMLWriter;

/**
 * Tally Prime "Import Data" XML: sales vouchers from the GST invoices and receipt/payment vouchers from the money taken.
 * Written from Tally's documented voucher format and checked here only for well-formed XML and balanced vouchers.
 * It has NOT been imported into a live Tally company. Try it on a test company first and let the hotel's CA confirm the
 * ledger names (they must match the ledgers in the books, or let the import create them from the masters section).
 */
class TallyExport
{
    public const DEFAULTS = [
        'company' => '', 'sales_room' => 'Room Revenue', 'sales_restaurant' => 'Restaurant Sales', 'sales_other' => 'Other Hotel Income',
        'cgst' => 'Output CGST', 'sgst' => 'Output SGST', 'roundoff' => 'Round Off', 'cash' => 'Cash', 'bank' => 'Bank Account (Receipts)', 'walkin' => 'Walk-in Guests',
    ];

    public static function settings(): array
    {
        return array_merge(self::DEFAULTS, (array) (Tenant::hotel()?->settings['tally'] ?? []), ['company' => (Tenant::hotel()?->settings['tally']['company'] ?? '') ?: (Tenant::hotel()?->name ?? '')]);
    }

    public static function saveSettings(array $in): void
    {
        $h = Tenant::hotel();
        $clean = [];
        foreach (array_keys(self::DEFAULTS) as $k) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($v !== '') {
                $clean[$k] = $v;
            }
        }
        $h->update(['settings' => array_merge((array) $h->settings, ['tally' => $clean])]);
    }

    private static function ledgerFor(string $sac, array $c): string
    {
        $sacs = config('hotel.sac');

        return match (true) {
            $sac === ($sacs['room'] ?? '9963') => $c['sales_room'],
            $sac === ($sacs['restaurant'] ?? '996331') => $c['sales_restaurant'],
            default => $c['sales_other'],
        };
    }

    private static function money(float $n): string
    {
        return number_format($n, 2, '.', '');
    }

    /** @return array{vouchers: array, parties: array} each voucher: date, type, number, party, narration, entries[[ledger, amount (+credit/-debit)]] */
    public static function vouchers(Carbon $from, Carbon $to, bool $sales = true, bool $receipts = true): array
    {
        $c = self::settings();
        $out = [];
        if ($sales) {
            Invoice::query()->where('status', 'issued')->whereBetween('issued_on', [$from->toDateString(), $to->toDateString()])->orderBy('id')->get()->each(function ($i) use ($c, &$out) {
                $by = [];
                foreach ($i->lines ?? [] as $l) {
                    $k = self::ledgerFor((string) ($l['sac'] ?? ''), $c);
                    $by[$k] = round(($by[$k] ?? 0) + (float) $l['taxable'], 2);
                }
                $cgst = round(array_sum(array_column($i->tax_breakup ?? [], 'cgst')), 2);
                $sgst = round(array_sum(array_column($i->tax_breakup ?? [], 'sgst')), 2);
                $grand = (float) $i->grand_total;
                $entries = [[$i->bill_to_name ?: $c['walkin'], -$grand]];
                foreach ($by as $ledger => $amt) {
                    $entries[] = [$ledger, $amt];
                }
                $cgst > 0 && $entries[] = [$c['cgst'], $cgst];
                $sgst > 0 && $entries[] = [$c['sgst'], $sgst];
                $diff = round($grand - array_sum($by) - $cgst - $sgst, 2);
                abs($diff) >= 0.01 && $entries[] = [$c['roundoff'], $diff];
                $out[] = ['date' => $i->issued_on->format('Ymd'), 'type' => 'Sales', 'number' => $i->number, 'party' => $i->bill_to_name ?: $c['walkin'],
                    'narration' => 'Hotel invoice '.$i->number, 'entries' => $entries];
            });
        }
        if ($receipts) {
            Payment::query()->with('reservation.guest')->where('status', 'paid')->whereNotIn('type', ['credit'])->where('method', '!=', 'credit')
                ->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->orderBy('paid_at')->get()->each(function ($p) use ($c, &$out) {
                    $party = $p->reservation?->guest?->name ?: $c['walkin'];
                    $money = $p->method === 'cash' ? $c['cash'] : $c['bank'];
                    $amt = (float) $p->amount;
                    $refund = $p->type === 'refund';
                    $out[] = ['date' => $p->paid_at->format('Ymd'), 'type' => $refund ? 'Payment' : 'Receipt', 'number' => ($refund ? 'PAY-' : 'RCPT-').$p->id, 'party' => $party,
                        'narration' => ucfirst($p->method).' '.($refund ? 'refund' : 'received').($p->reservation ? ' for '.$p->reservation->reference : ''),
                        'entries' => $refund ? [[$party, -$amt], [$money, $amt]] : [[$money, -$amt], [$party, $amt]]];
                });
        }

        return ['vouchers' => $out, 'parties' => collect($out)->pluck('party')->unique()->values()->all()];
    }

    public static function xml(Carbon $from, Carbon $to, bool $sales = true, bool $receipts = true, bool $masters = true): string
    {
        $c = self::settings();
        $v = self::vouchers($from, $to, $sales, $receipts);
        $w = new XMLWriter;
        $w->openMemory();
        $w->setIndent(true);
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement('ENVELOPE');
        $w->startElement('HEADER');
        $w->writeElement('TALLYREQUEST', 'Import Data');
        $w->endElement();
        $w->startElement('BODY');
        $w->startElement('IMPORTDATA');
        $w->startElement('REQUESTDESC');
        $w->writeElement('REPORTNAME', 'All Masters');
        $w->startElement('STATICVARIABLES');
        $w->writeElement('SVCURRENTCOMPANY', $c['company']);
        $w->endElement();
        $w->endElement();
        $w->startElement('REQUESTDATA');

        if ($masters) {
            $fixed = [
                [$c['sales_room'], 'Sales Accounts'], [$c['sales_restaurant'], 'Sales Accounts'], [$c['sales_other'], 'Sales Accounts'],
                [$c['cgst'], 'Duties & Taxes'], [$c['sgst'], 'Duties & Taxes'], [$c['roundoff'], 'Indirect Expenses'],
                [$c['cash'], 'Cash-in-hand'], [$c['bank'], 'Bank Accounts'],
            ];
            foreach ($v['parties'] as $p) {
                $fixed[] = [$p, 'Sundry Debtors'];
            }
            foreach ($fixed as [$name, $parent]) {
                $w->startElement('TALLYMESSAGE');
                $w->writeAttribute('xmlns:UDF', 'TallyUDF');
                $w->startElement('LEDGER');
                $w->writeAttribute('NAME', $name);
                $w->writeAttribute('ACTION', 'Create');
                $w->startElement('NAME.LIST');
                $w->writeElement('NAME', $name);
                $w->endElement();
                $w->writeElement('PARENT', $parent);
                $w->endElement();
                $w->endElement();
            }
        }

        foreach ($v['vouchers'] as $x) {
            $w->startElement('TALLYMESSAGE');
            $w->writeAttribute('xmlns:UDF', 'TallyUDF');
            $w->startElement('VOUCHER');
            $w->writeAttribute('VCHTYPE', $x['type']);
            $w->writeAttribute('ACTION', 'Create');
            $w->writeAttribute('OBJVIEW', 'Accounting Voucher View');
            $w->writeElement('DATE', $x['date']);
            $w->writeElement('VOUCHERTYPENAME', $x['type']);
            $w->writeElement('VOUCHERNUMBER', $x['number']);
            $w->writeElement('PARTYLEDGERNAME', $x['party']);
            $w->writeElement('NARRATION', $x['narration']);
            $w->writeElement('PERSISTEDVIEW', 'Accounting Voucher View');
            foreach ($x['entries'] as [$ledger, $amt]) {
                $w->startElement('ALLLEDGERENTRIES.LIST');
                $w->writeElement('LEDGERNAME', $ledger);
                $w->writeElement('ISDEEMEDPOSITIVE', $amt < 0 ? 'Yes' : 'No');
                $w->writeElement('AMOUNT', self::money($amt));
                $w->endElement();
            }
            $w->endElement();
            $w->endElement();
        }

        $w->endElement();
        $w->endElement();
        $w->endElement();
        $w->endElement();
        $w->endElement();

        return $w->outputMemory();
    }

    /** A plain day book for the same period, for checking against the XML or importing by hand. */
    public static function rows(Carbon $from, Carbon $to): array
    {
        $rows = [];
        foreach (self::vouchers($from, $to)['vouchers'] as $x) {
            foreach ($x['entries'] as [$ledger, $amt]) {
                $rows[] = [Carbon::createFromFormat('Ymd', $x['date'])->toDateString(), $x['type'], $x['number'], $x['party'], $ledger, $amt < 0 ? self::money(-$amt) : '', $amt > 0 ? self::money($amt) : '', $x['narration']];
            }
        }

        return $rows;
    }
}
