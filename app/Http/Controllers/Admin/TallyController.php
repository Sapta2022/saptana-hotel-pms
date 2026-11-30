<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\TallyExport;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TallyController extends Controller
{
    public function index(Request $r)
    {
        $from = $r->filled('from') ? Carbon::parse($r->input('from')) : today()->startOfMonth();
        $to = $r->filled('to') ? Carbon::parse($r->input('to')) : today();
        $v = TallyExport::vouchers($from, $to);

        return view('admin.tally.index', ['s' => TallyExport::settings(), 'from' => $from, 'to' => $to, 'v' => $v,
            'sales' => collect($v['vouchers'])->where('type', 'Sales')->count(), 'money' => collect($v['vouchers'])->whereIn('type', ['Receipt', 'Payment'])->count()]);
    }

    public function settings(Request $r)
    {
        TallyExport::saveSettings($r->validate(array_fill_keys(array_keys(TallyExport::DEFAULTS), 'nullable|string|max:120')));

        return back()->with('ok', 'Tally names saved.');
    }

    public function download(Request $r)
    {
        $d = $r->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from', 'format' => 'required|in:xml,csv']);
        $from = Carbon::parse($d['from']);
        $to = Carbon::parse($d['to']);
        $name = 'tally-'.$from->format('Ymd').'-'.$to->format('Ymd');

        if ($d['format'] === 'xml') {
            return response(TallyExport::xml($from, $to, $r->boolean('sales', true), $r->boolean('receipts', true), $r->boolean('masters', true)), 200,
                ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$name.'.xml"']);
        }
        $rows = TallyExport::rows($from, $to);

        return response()->streamDownload(function () use ($rows) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Date', 'Voucher type', 'Number', 'Party', 'Ledger', 'Debit', 'Credit', 'Narration']);
            foreach ($rows as $row) {
                fputcsv($f, $row);
            }
            fclose($f);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
