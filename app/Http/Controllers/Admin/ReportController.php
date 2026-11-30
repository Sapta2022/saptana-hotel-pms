<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $r)
    {
        $key = array_key_exists($r->input('report'), ReportService::REPORTS) ? $r->input('report') : 'daily';
        $from = $r->filled('from') ? Carbon::parse($r->input('from')) : today()->startOfMonth();
        $to = $r->filled('to') ? Carbon::parse($r->input('to')) : today();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 92) {
            $to = $from->copy()->addDays(92);
        }
        $report = ReportService::run($key, $from, $to);

        if ($r->boolean('csv')) {
            return response()->streamDownload(function () use ($report) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $report['columns']);
                foreach ($report['rows'] as $row) {
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row));
                }
                if ($report['totals']) {
                    fputcsv($out, $report['totals']);
                }
                fclose($out);
            }, $key.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('admin.reports.index', compact('report', 'key', 'from', 'to'));
    }
}
