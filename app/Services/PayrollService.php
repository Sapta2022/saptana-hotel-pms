<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Models\RosterShift;
use App\Models\User;
use Carbon\Carbon;

/**
 * Month-end pay sheet (gross, before PF/ESI/TDS - those depend on your accountant's rules).
 *
 * Each day counts as one of:
 *   present (full day) | half day | paid leave | weekly off (paid) | unpaid leave | absent
 * Order of checks for a day: approved leave, then a clock-in record, then a rostered "off",
 * then a rostered shift with no clock-in (absent). With no roster entry, the weekly-off day is off and any other day
 * without a clock-in is absent. Days after today, or before the joining date, are not counted.
 * Pay = monthly salary / days in the month x payable days.
 */
class PayrollService
{
    public static function month(Carbon $month): array
    {
        $first = $month->copy()->startOfMonth();
        $last = $month->copy()->endOfMonth()->startOfDay();
        $through = $last->gt(today()) ? today() : $last;
        $dim = $first->daysInMonth;

        $attendance = AttendanceRecord::query()->whereBetween('work_date', [$first->toDateString(), $last->toDateString()])->get()->groupBy('user_id');
        $leaves = LeaveRequest::query()->where('status', 'approved')->where('from_date', '<=', $last->toDateString())->where('to_date', '>=', $first->toDateString())->get()->groupBy('user_id');
        $roster = RosterShift::query()->whereBetween('shift_date', [$first->toDateString(), $last->toDateString()])->get()->groupBy('user_id');

        $rows = [];
        foreach (RosterService::staff() as $u) {
            $r = ['user' => $u, 'salary' => $u->monthly_salary !== null ? (float) $u->monthly_salary : null,
                'present' => 0.0, 'half' => 0, 'leave_paid' => 0, 'off' => 0, 'leave_unpaid' => 0, 'absent' => 0.0, 'absent_dates' => [], 'no_clock_out' => [], 'counted' => 0];
            $att = ($attendance[$u->id] ?? collect())->groupBy(fn ($a) => $a->work_date->toDateString());
            $lv = $leaves[$u->id] ?? collect();
            $ro = ($roster[$u->id] ?? collect())->keyBy(fn ($s) => $s->shift_date->toDateString());

            for ($d = $first->copy(); $d->lte($through); $d->addDay()) {
                if ($u->joined_on && $d->lt($u->joined_on)) {
                    continue;
                }
                $r['counted']++;
                $key = $d->toDateString();
                $leave = $lv->first(fn ($l) => $d->betweenIncluded($l->from_date, $l->to_date));
                if ($leave) {
                    $leave->type === 'unpaid' ? $r['leave_unpaid']++ : $r['leave_paid']++;
                    continue;
                }
                $recs = $att[$key] ?? null;
                if ($recs) {
                    $hours = 0.0;
                    $open = false;
                    foreach ($recs as $a) {
                        $h = AttendanceService::hours($a);
                        $h === null ? $open = true : $hours += $h;
                    }
                    if ($open) {
                        // No clock-out: count the day but flag it for the manager (unless it is still today).
                        $r['present']++;
                        if (! $d->isToday()) {
                            $r['no_clock_out'][] = $d->format('d M');
                        }
                    } elseif ($hours >= (float) config('hotel.full_day_hours')) {
                        $r['present']++;
                    } elseif ($hours >= (float) config('hotel.half_day_hours')) {
                        $r['half']++;
                        $r['absent'] += 0.5;
                        $r['absent_dates'][] = $d->format('d M').' (half)';
                    } else {
                        $r['absent']++;
                        $r['absent_dates'][] = $d->format('d M');
                    }
                    continue;
                }
                $shift = $ro[$key] ?? null;
                if ($shift ? $shift->shift === 'off' : $d->dayOfWeek === (int) config('hotel.weekly_off_day', 0)) {
                    $r['off']++;
                    continue;
                }
                $r['absent']++;
                $r['absent_dates'][] = $d->format('d M');
            }
            $r['payable'] = $r['present'] + 0.5 * $r['half'] + $r['leave_paid'] + $r['off'];
            $r['gross'] = $r['salary'] !== null ? round($r['salary'] / $dim * $r['payable'], 2) : null;
            $rows[] = $r;
        }

        return ['month' => $first, 'days_in_month' => $dim, 'through' => $through, 'rows' => $rows,
            'total' => round(collect($rows)->sum(fn ($r) => $r['gross'] ?? 0), 2), 'in_progress' => $last->gt(today())];
    }

    public static function csv(array $p): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Month', 'Staff', 'Designation', 'Role', 'Monthly salary', 'Days in month', 'Days counted', 'Present', 'Half days', 'Paid leave', 'Weekly off', 'Unpaid leave', 'Absent', 'Payable days', 'Gross pay', 'Absent on', 'Clock-out missing on']);
        foreach ($p['rows'] as $r) {
            fputcsv($out, [$p['month']->format('M Y'), $r['user']->name, $r['user']->designation, $r['user']->role, $r['salary'], $p['days_in_month'], $r['counted'], $r['present'], $r['half'],
                $r['leave_paid'], $r['off'], $r['leave_unpaid'], $r['absent'], $r['payable'], $r['gross'], implode('; ', $r['absent_dates']), implode('; ', $r['no_clock_out'])]);
        }
        fputcsv($out, ['', 'TOTAL', '', '', '', '', '', '', '', '', '', '', '', '', $p['total']]);
        rewind($out);

        return stream_get_contents($out);
    }
}
