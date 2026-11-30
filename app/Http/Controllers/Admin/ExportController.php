<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV downloads that open in Excel. Dates filter on stay (reservations), issue date (invoices) or payment date. */
class ExportController extends Controller
{
    public function reservations(Request $r)
    {
        $q = Reservation::query()->with(['guest', 'roomType', 'room'])->orderBy('check_in');
        $this->range($q, 'check_in', $r);

        return $this->csv('reservations', ['Reference', 'Guest', 'Phone', 'Room type', 'Room', 'Check-in', 'Check-out', 'Nights', 'Status', 'Source', 'Total', 'Paid', 'Balance'], $q, fn ($x) => [
            $x->reference, $x->guest?->name, $x->guest?->phone, $x->roomType?->name, $x->room?->number, $x->check_in->toDateString(), $x->check_out->toDateString(),
            $x->nights(), $x->status, $x->source, $x->total_amount, $x->paid(), $x->balance(),
        ]);
    }

    public function guests(Request $r)
    {
        return $this->csv('guests', ['Name', 'Phone', 'Email', 'City', 'Nationality', 'ID type', 'ID number', 'Stays', 'VIP'], Guest::query()->orderBy('name'), fn ($g) => [
            $g->name, $g->phone, $g->email, $g->city, $g->nationality, $g->id_type, $g->id_number, $g->stays_count, $g->vip ? 'Yes' : 'No',
        ]);
    }

    public function invoices(Request $r)
    {
        $q = Invoice::query()->orderBy('id');
        $this->range($q, 'issued_on', $r);

        return $this->csv('invoices', ['Invoice no', 'Date', 'Bill to', 'GSTIN', 'Taxable', 'CGST', 'SGST', 'Total GST', 'Grand total', 'Status'], $q, fn ($i) => [
            $i->number, $i->issued_on->toDateString(), $i->bill_to_name, $i->bill_to_gstin, $i->taxable_total,
            round($i->tax_total / 2, 2), round($i->tax_total - round($i->tax_total / 2, 2), 2), $i->tax_total, $i->grand_total, $i->status,
        ]);
    }

    public function payments(Request $r)
    {
        $q = Payment::query()->with('reservation')->where('status', 'paid')->orderBy('paid_at');
        if ($r->filled('from')) {
            $q->whereDate('paid_at', '>=', $r->input('from'));
        }
        if ($r->filled('to')) {
            $q->whereDate('paid_at', '<=', $r->input('to'));
        }

        return $this->csv('payments', ['Date', 'Booking', 'Type', 'Method', 'Amount', 'Reference', 'Demo'], $q, fn ($p) => [
            optional($p->paid_at)->format('Y-m-d H:i'), $p->reservation?->reference, $p->type, $p->method, $p->amount, $p->reference, $p->demo ? 'Yes' : '',
        ]);
    }

    private function range($q, string $col, Request $r): void
    {
        if ($r->filled('from')) {
            $q->where($col, '>=', $r->input('from'));
        }
        if ($r->filled('to')) {
            $q->where($col, '<=', $r->input('to'));
        }
    }

    private function csv(string $name, array $head, $query, callable $row): StreamedResponse
    {
        $file = $name.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($head, $query, $row) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 and the rupee sign correctly
            fputcsv($out, $head);
            $query->chunk(500, function ($chunk) use ($out, $row) {
                foreach ($chunk as $x) {
                    // Stop spreadsheet formulas typed into a name or note from running when the file is opened.
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row($x)));
                }
            });
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
