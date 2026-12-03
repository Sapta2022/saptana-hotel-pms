<?php

namespace App\Services;

use App\Models\BanquetEvent;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\Money;
use App\Support\Pdf\SimplePdf;
use App\Support\Tenant;

/** The downloadable PDFs: guest tax invoices, banquet quotes and invoices, supplier statements and purchase orders. */
class PdfDocuments
{
    private static function n(float|int|string|null $v): string
    {
        return number_format((float) $v, 2);
    }

    private static function pct(float $r): string
    {
        return rtrim(rtrim(number_format($r, 2), '0'), '.').'%';
    }

    private static function hotel(?int $id = null): Hotel
    {
        return Hotel::query()->findOrFail($id ?? Tenant::id());
    }

    /** Letterhead, then the document title and its number block. Leaves the cursor below both. */
    private static function head(SimplePdf $p, Hotel $h, string $title, array $right): void
    {
        $p->text($p->margin, $p->y, $h->name, 16, true);
        $y = $p->y + 21;
        foreach (array_filter([trim(($h->address ?? '').', '.($h->city ?? '').' '.($h->state ?? ''), ', '), trim(($h->phone ?? '').'  '.($h->email ?? '')), $h->gstin ? 'GSTIN: '.$h->gstin : null]) as $l) {
            $p->text($p->margin, $y, $l, 9, false, [0.3, 0.3, 0.3]);
            $y += 12;
        }
        $p->textRight(SimplePdf::W - $p->margin, $p->y, $title, 15, true);
        $ry = $p->y + 21;
        foreach ($right as $l) {
            $p->textRight(SimplePdf::W - $p->margin, $ry, $l, 9);
            $ry += 12;
        }
        $p->y = max($y, $ry) + 6;
        $p->line($p->margin, $p->y, SimplePdf::W - $p->margin, $p->y, 1, [0.06, 0.3, 0.36]);
        $p->y += 12;
    }

    private static function lineTable(SimplePdf $p, array $lines): void
    {
        $rows = [];
        foreach ($lines as $l) {
            $rows[] = [$l['desc'], $l['sac'] ?? '', rtrim(rtrim(number_format((float) $l['qty'], 2), '0'), '.'), self::n($l['unit']), self::n($l['taxable']), self::pct((float) $l['gst_rate']), self::n($l['tax'])];
        }
        $p->table([['Description', 207, 'L'], ['SAC', 50, 'L'], ['Qty', 36, 'R'], ['Rate', 62, 'R'], ['Taxable', 62, 'R'], ['GST', 38, 'R'], ['GST amt', 60, 'R']], $rows);
    }

    private static function totals(SimplePdf $p, array $lines, array $extra = []): void
    {
        [$breakup, $taxable, $tax, $grand] = InvoiceService::totals($lines);
        $p->y += 10;
        $p->ensure(60 + count($breakup) * 14);
        $x = $p->margin;
        $y = $p->y;
        $p->text($x, $y, 'GST summary', 9, true);
        $y += 13;
        foreach ($breakup as $b) {
            $p->text($x, $y, self::pct($b['rate']).' on '.self::n($b['taxable']).':  CGST '.self::n($b['cgst']).'  SGST '.self::n($b['sgst']), 9);
            $y += 12;
        }
        $rx = SimplePdf::W - $p->margin;
        $ry = $p->y;
        foreach (array_merge([['Taxable value', self::n($taxable), false], ['Total GST', self::n($tax), false], ['Grand total', 'Rs. '.self::n($grand), true]], array_map(fn ($e) => [$e[0], $e[1], false], $extra)) as $row) {
            $p->text($rx - 190, $ry, $row[0], $row[2] ? 11 : 9, $row[2]);
            $p->textRight($rx, $ry, $row[1], $row[2] ? 11 : 9, $row[2]);
            $ry += $row[2] ? 16 : 13;
        }
        $p->y = max($y, $ry) + 6;
        $p->paragraph('Amount in words: '.Money::inWords($grand), 9, true);
    }

    public static function invoice(Invoice $inv): string
    {
        $inv->loadMissing(['reservation.guest', 'reservation.payments']);
        $h = self::hotel($inv->hotel_id);
        $res = $inv->reservation;
        $p = new SimplePdf($h->name.' - '.$inv->number);
        self::head($p, $h, 'TAX INVOICE', ['No: '.$inv->number, 'Date: '.$inv->issued_on->format('d M Y'), $res ? 'Booking: '.$res->reference : '']);
        if ($inv->status === 'void') {
            $p->paragraph('VOID - '.$inv->void_reason, 11, true, null, null, [0.75, 0.1, 0.1]);
        }
        $p->text($p->margin, $p->y, 'Bill to', 9, true);
        $p->y += 12;
        $p->paragraph($inv->bill_to_name.($inv->bill_to_address ? "\n".$inv->bill_to_address : '').($inv->bill_to_gstin ? "\nGSTIN: ".$inv->bill_to_gstin : ''), 9, false, null, 260);
        if ($res) {
            $p->text(330, $p->y - 36, 'Stay: '.$res->check_in->format('d M Y').' to '.$res->check_out->format('d M Y'), 9);
            $p->text(330, $p->y - 24, $res->nights().' night(s). Place of supply: '.$h->state, 9);
        }
        $p->y += 8;
        self::lineTable($p, $inv->lines);
        $extra = [];
        if ($res) {
            $paid = $res->paid();
            $extra = [['Received', self::n($paid)], ['Balance', self::n($inv->grand_total - $paid)]];
        }
        self::totals($p, $inv->lines, $extra);
        $p->y += 10;
        $p->paragraph('Room SAC 9963 (accommodation). Intra-state supply: CGST + SGST. Subject to '.$h->city.' jurisdiction. This is a computer generated invoice.', 8, false, null, null, [0.4, 0.4, 0.4]);

        return $p->output();
    }

    public static function banquet(BanquetEvent $e): string
    {
        $e->loadMissing('hall');
        $h = self::hotel($e->hotel_id);
        $lines = BanquetService::lines($e);
        $isInvoice = (bool) $e->invoice_no;
        $p = new SimplePdf($h->name.' - '.($e->invoice_no ?: $e->number));
        self::head($p, $h, $isInvoice ? 'TAX INVOICE' : 'QUOTATION', [($isInvoice ? 'Invoice: '.$e->invoice_no : 'Ref: '.$e->number), $isInvoice ? 'Date: '.$e->invoiced_on->format('d M Y') : 'Date: '.today()->format('d M Y'), 'Event ref: '.$e->number]);
        $p->text($p->margin, $p->y, 'Client', 9, true);
        $p->y += 12;
        $p->paragraph($e->client_name.($e->client_address ? "\n".$e->client_address : '').($e->client_phone ? "\n".$e->client_phone : '').($e->client_gstin ? "\nGSTIN: ".$e->client_gstin : ''), 9, false, null, 260);
        $p->text(330, $p->y - 48, 'Event: '.(config('hotel.banquet_types')[$e->type] ?? $e->type), 9, true);
        $p->text(330, $p->y - 36, $e->event_date->format('D, d M Y').', '.$e->start_time.' - '.$e->end_time, 9);
        $p->text(330, $p->y - 24, ($e->hall?->name ?? 'Hall to be decided').', '.$e->guests.' guests', 9);
        $p->y += 8;
        self::lineTable($p, $lines);
        self::totals($p, $lines, [['Received', self::n($e->paid())], ['Balance due', self::n($e->balance())]]);
        $p->y += 10;
        $p->paragraph($isInvoice ? 'Intra-state supply: CGST + SGST. Subject to '.$h->city.' jurisdiction. This is a computer generated invoice.'
            : 'This quotation is valid for 7 days. The date is held only after an advance is received. Prices include GST as shown above.', 8, false, null, null, [0.4, 0.4, 0.4]);

        return $p->output();
    }

    public static function statement(Supplier $s, ?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): string
    {
        $h = self::hotel($s->hotel_id);
        $p = new SimplePdf($h->name.' - Supplier statement');
        self::head($p, $h, 'SUPPLIER STATEMENT', [$s->name, 'As on '.today()->format('d M Y'), $s->gstin ? 'GSTIN: '.$s->gstin : '']);
        $rows = [];
        foreach (PayablesService::ledger($s, $from, $to) as $r) {
            $rows[] = [$r['date'] ? \Carbon\Carbon::parse($r['date'])->format('d M Y') : '', $r['text'], $r['credit'] ? self::n($r['credit']) : '', $r['debit'] ? self::n($r['debit']) : '', self::n($r['balance'])];
        }
        $p->table([['Date', 70, 'L'], ['Details', 215, 'L'], ['Bills (owed)', 80, 'R'], ['Paid', 70, 'R'], ['Balance owed', 80, 'R']], $rows);
        $p->y += 10;
        $p->paragraph('Balance owed to '.$s->name.': Rs. '.self::n(PayablesService::balance($s)), 11, true);

        return $p->output();
    }

    public static function purchaseOrder(PurchaseOrder $po): string
    {
        $po->loadMissing(['supplier', 'lines']);
        $h = self::hotel($po->hotel_id);
        $p = new SimplePdf($h->name.' - '.$po->number);
        self::head($p, $h, 'PURCHASE ORDER', ['No: '.$po->number, 'Date: '.$po->order_date->format('d M Y'), $po->expected_on ? 'Expected: '.$po->expected_on->format('d M Y') : '']);
        $p->text($p->margin, $p->y, 'To', 9, true);
        $p->y += 12;
        $p->paragraph($po->supplier?->name.($po->supplier?->address ? "\n".$po->supplier->address : '').($po->supplier?->phone ? "\n".$po->supplier->phone : '').($po->supplier?->gstin ? "\nGSTIN: ".$po->supplier->gstin : ''), 9, false, null, 300);
        $p->y += 8;
        $rows = $po->lines->map(fn ($l) => [$l->name, rtrim(rtrim((string) $l->quantity, '0'), '.'), self::n($l->unit_cost), self::pct((float) $l->gst_rate), self::n($l->total)])->all();
        $rows[] = ['GST', '', '', '', self::n($po->tax_total)];
        $rows[] = ['Total', '', '', '', 'Rs. '.self::n($po->total)];
        $p->table([['Item', 235, 'L'], ['Qty', 60, 'R'], ['Cost', 80, 'R'], ['GST', 60, 'R'], ['Amount', 80, 'R']], $rows, array_fill(0, count($rows) - 2, false) + [count($rows) - 2 => true, count($rows) - 1 => true]);
        if ($po->notes) {
            $p->y += 10;
            $p->paragraph('Notes: '.$po->notes, 9);
        }

        return $p->output();
    }
}
