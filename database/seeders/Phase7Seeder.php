<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Models\RosterShift;
use App\Models\User;
use App\Services\RosterService;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/** Staff salaries and designations, two weeks of roster, ten days of attendance, and two leave requests. */
class Phase7Seeder extends Seeder
{
    public function run(): void
    {
        // The demo hotel is in Kolkata (Park Street area). Real hotels set their own position on the Staff & HR screen.
        Tenant::hotel()?->update(['latitude' => 22.5535, 'longitude' => 88.3520, 'attendance_radius_m' => 150]);

        $pay = [
            'manager@example.com' => ['General Manager', 45000], 'frontdesk@example.com' => ['Front Desk Executive', 22000],
            'housekeeping@example.com' => ['Housekeeping Supervisor', 16000], 'kitchen@example.com' => ['Head Cook', 24000],
            'maintenance@example.com' => ['Maintenance Technician', 20000], 'accounts@example.com' => ['Accountant', 28000], 'staff@example.com' => ['Bellboy', 15000],
        ];
        foreach ($pay as $email => [$title, $salary]) {
            User::query()->where('email', $email)->update(['designation' => $title, 'monthly_salary' => $salary, 'joined_on' => today()->subYear()->toDateString()]);
        }

        $shiftFor = ['manager' => 'general', 'front_desk' => 'morning', 'housekeeping' => 'morning', 'kitchen' => 'evening', 'maintenance' => 'general', 'accountant' => 'general', 'staff' => 'morning'];
        $monday = RosterService::monday(today())->subWeek();
        $staff = RosterService::staff();
        foreach (range(0, 20) as $i) {
            $day = $monday->copy()->addDays($i);
            foreach ($staff as $u) {
                $key = $day->dayOfWeek === 0 ? 'off' : ($shiftFor[$u->role] ?? 'general');
                [, $from, $to] = config('hotel.shifts.'.$key);
                RosterShift::create(['user_id' => $u->id, 'shift_date' => $day->toDateString(), 'shift' => $key, 'starts_at' => $from, 'ends_at' => $to]);
            }
        }

        foreach ($staff as $n => $u) {
            foreach (range(10, 1) as $back) {
                $day = today()->subDays($back);
                if ($day->dayOfWeek === 0 || ($n === 2 && $back === 4)) {
                    continue; // Sunday off; the housekeeper missed one day
                }
                $shift = RosterShift::query()->where('user_id', $u->id)->whereDate('shift_date', $day)->first();
                $start = Carbon::parse($day->toDateString().' '.($shift?->starts_at ?? '09:00'));
                $late = ($n === 1 && $back === 3) ? 35 : 0;
                $in = $start->copy()->addMinutes($late + (($n + $back) % 5) - 2);
                $out = $in->copy()->addHours(9)->subMinutes(($n * 7 + $back) % 20);
                AttendanceRecord::create(['user_id' => $u->id, 'work_date' => $day->toDateString(), 'clock_in' => $in, 'clock_out' => $out,
                    'in_lat' => 22.5536, 'in_lng' => 88.3521, 'in_distance_m' => 14, 'in_on_site' => true, 'out_on_site' => true]);
            }
        }
        $off = $staff->get(3);
        if ($off) {
            $r = AttendanceRecord::query()->where('user_id', $off->id)->latest('work_date')->first();
            $r?->update(['in_lat' => 22.5700, 'in_lng' => 88.3700, 'in_distance_m' => 2350, 'in_on_site' => false]);
        }

        if ($k = User::query()->where('email', 'kitchen@example.com')->first()) {
            LeaveRequest::create(['user_id' => $k->id, 'from_date' => today()->addDays(10)->toDateString(), 'to_date' => today()->addDays(12)->toDateString(), 'type' => 'casual', 'reason' => 'Family function', 'status' => 'approved', 'decided_at' => now()]);
        }
        if ($h = User::query()->where('email', 'housekeeping@example.com')->first()) {
            LeaveRequest::create(['user_id' => $h->id, 'from_date' => today()->addDays(5)->toDateString(), 'to_date' => today()->addDays(5)->toDateString(), 'type' => 'sick', 'reason' => 'Doctor appointment', 'status' => 'pending']);
        }
    }
}
