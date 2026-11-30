<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Models\RosterShift;
use App\Services\AttendanceService;
use App\Services\RosterService;
use App\Support\Activity;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Manager's staff screens: overview, roster, attendance. */
class HrController extends Controller
{
    public function index()
    {
        $staff = RosterService::staff();
        $records = AttendanceRecord::query()->whereDate('work_date', today())->get()->groupBy('user_id');
        $shifts = RosterShift::query()->whereDate('shift_date', today())->get()->keyBy('user_id');
        $onLeave = LeaveRequest::query()->where('status', 'approved')->where('from_date', '<=', today()->toDateString())->where('to_date', '>=', today()->toDateString())->pluck('user_id')->all();

        return view('admin.hr.index', [
            'staff' => $staff, 'records' => $records, 'shifts' => $shifts, 'onLeave' => $onLeave, 'site' => AttendanceService::site(), 'hotel' => Tenant::hotel(),
            'pendingLeave' => LeaveRequest::query()->where('status', 'pending')->count(),
        ]);
    }

    public function location(Request $r)
    {
        $d = $r->validate(['latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude', 'attendance_radius_m' => 'required|integer|min:30|max:2000']);
        Tenant::hotel()->update(['latitude' => $d['latitude'] ?? null, 'longitude' => $d['longitude'] ?? null, 'attendance_radius_m' => $d['attendance_radius_m']]);
        Activity::log('hr.location', null, 'Attendance location '.(isset($d['latitude']) ? 'set' : 'cleared'));

        return back()->with('ok', isset($d['latitude']) ? 'Attendance location saved.' : 'Location cleared: clock-ins will not be checked against a place.');
    }

    public function roster(Request $r)
    {
        $monday = RosterService::monday($r->filled('week') ? Carbon::parse($r->input('week')) : today());

        return view('admin.hr.roster', [
            'monday' => $monday, 'days' => collect(range(0, 6))->map(fn ($i) => $monday->copy()->addDays($i)), 'staff' => RosterService::staff(),
            'grid' => RosterService::week($monday),
            'leave' => LeaveRequest::query()->where('status', 'approved')->where('from_date', '<=', $monday->copy()->addDays(6)->toDateString())->where('to_date', '>=', $monday->toDateString())->get()->groupBy('user_id'),
        ]);
    }

    public function saveRoster(Request $r)
    {
        $d = $r->validate(['week' => 'required|date', 'shift' => 'nullable|array']);
        $monday = RosterService::monday(Carbon::parse($d['week']));
        try {
            RosterService::save($monday, $d['shift'] ?? []);
        } catch (\RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Roster saved.');
    }

    public function copyRoster(Request $r)
    {
        $d = $r->validate(['week' => 'required|date']);
        $monday = RosterService::monday(Carbon::parse($d['week']));
        $n = RosterService::copyWeek($monday->copy()->subWeek(), $monday);

        return back()->with($n ? 'ok' : 'err', $n ? 'Copied '.$n.' shift(s) from last week.' : 'Last week has no roster to copy.');
    }

    public function attendance(Request $r)
    {
        $date = $r->filled('date') ? Carbon::parse($r->input('date')) : today();
        $recs = AttendanceRecord::query()->with('user')->whereDate('work_date', $date)->orderBy('clock_in')->get();

        return view('admin.hr.attendance', [
            'date' => $date, 'recs' => $recs,
            'shifts' => RosterShift::query()->whereDate('shift_date', $date)->get()->keyBy('user_id'),
            'missing' => RosterService::staff()->filter(fn ($u) => ! $recs->contains('user_id', $u->id)),
        ]);
    }

    public function correct(Request $r, AttendanceRecord $record)
    {
        $d = $r->validate(['clock_in' => 'nullable|date_format:H:i', 'clock_out' => 'nullable|date_format:H:i', 'reason' => 'required|string|max:200']);
        AttendanceService::correct($record, $d['clock_in'] ?? null, $d['clock_out'] ?? null, $d['reason']);

        return back()->with('ok', 'Attendance corrected.');
    }

    /** Add a missing day: the person forgot to clock in at all. */
    public function addRecord(Request $r)
    {
        $d = $r->validate(['user_id' => 'required|integer', 'date' => 'required|date|before_or_equal:today', 'clock_in' => 'required|date_format:H:i', 'clock_out' => 'nullable|date_format:H:i', 'reason' => 'required|string|max:200']);
        abort_unless(RosterService::staff()->contains('id', (int) $d['user_id']), 404);
        $rec = AttendanceRecord::create(['user_id' => $d['user_id'], 'work_date' => $d['date'], 'clock_in' => Carbon::parse($d['date'].' '.$d['clock_in']), 'note' => 'Added by manager']);
        AttendanceService::correct($rec, $d['clock_in'], $d['clock_out'] ?? null, $d['reason']);

        return back()->with('ok', 'Attendance added.');
    }
}
