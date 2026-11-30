<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PayrollService;
use App\Support\Activity;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    public function index(Request $r)
    {
        $month = $r->filled('month') ? Carbon::parse($r->input('month').'-01') : today()->startOfMonth();
        $p = PayrollService::month($month);
        if ($r->boolean('csv')) {
            Activity::log('payroll.exported', null, 'Payroll sheet for '.$month->format('M Y').' downloaded');

            return response(PayrollService::csv($p), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="payroll-'.$month->format('Y-m').'.csv"']);
        }

        return view('admin.hr.payroll', ['p' => $p, 'month' => $month]);
    }
}
