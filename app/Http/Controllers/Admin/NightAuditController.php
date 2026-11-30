<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashShift;
use App\Models\NightAudit;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\FolioService;
use App\Services\ReportService;
use App\Support\Activity;
use Illuminate\Http\Request;

class NightAuditController extends Controller
{
    public function index()
    {
        $date = FolioService::businessDate();
        $d = $date->toDateString();

        return view('admin.audit.index', [
            'date' => $date, 'canRun' => $date->lte(today()),
            'notArrived' => Reservation::query()->with('guest')->whereIn('status', ['pending', 'confirmed'])->where('check_in', '<=', $d)->get(),
            'overstays' => Reservation::query()->with(['guest', 'room'])->where('status', 'checked_in')->where('check_out', '<=', $d)->get(),
            'inHouseOwing' => Reservation::query()->with(['guest', 'room'])->where('status', 'checked_in')->get()->filter(fn ($r) => $r->balance() > 0.009),
            'openShifts' => CashShift::query()->with('user')->whereNull('closed_at')->get(),
            'dirty' => Room::query()->where('status', 'dirty')->count(),
            'preview' => ReportService::day($date),
            'history' => NightAudit::query()->orderByDesc('business_date')->limit(20)->get(),
        ]);
    }

    public function run(Request $r)
    {
        $date = FolioService::businessDate();
        if ($date->gt(today())) {
            return back()->with('err', 'The business day has not started yet, so it cannot be audited.');
        }
        $d = $date->toDateString();
        if ($r->boolean('mark_no_shows')) {
            Reservation::query()->whereIn('status', ['pending', 'confirmed'])->where('check_in', '<=', $d)->get()->each(function ($res) {
                $res->update(['status' => 'no_show']);
                Activity::log('reservation.no_show', $res, $res->reference.' marked no-show by night audit');
            });
        }
        $summary = ReportService::day($date);
        $audit = NightAudit::create(['business_date' => $d, 'run_by' => auth()->id(), 'summary' => $summary, 'locked' => true]);
        Activity::log('audit.run', $audit, 'Night audit for '.$date->format('d M Y').': '.$summary['rooms_occupied'].' rooms, revenue '.\App\Support\Money::inr($summary['total_revenue']));

        return redirect()->route('admin.audit.show', $audit)->with('ok', 'Night audit done. '.$date->format('d M Y').' is now closed; new charges go to '.$date->copy()->addDay()->format('d M').'.');
    }

    public function show(NightAudit $audit)
    {
        return view('admin.audit.show', ['audit' => $audit, 's' => $audit->summary]);
    }

    /** Owner only: reopen the latest closed day to correct a mistake. Always logged. */
    public function reopen(Request $r, NightAudit $audit)
    {
        abort_unless(auth()->user()->isOwner(), 403);
        $d = $r->validate(['reason' => 'required|string|max:200']);
        if (NightAudit::query()->where('business_date', '>', $audit->business_date)->exists()) {
            return back()->with('err', 'Only the most recent audit can be reopened.');
        }
        Activity::log('audit.reopened', $audit, 'Reopened '.$audit->business_date->format('d M Y').': '.$d['reason']);
        $audit->delete();

        return redirect()->route('admin.audit.index')->with('ok', 'Day reopened.');
    }
}
