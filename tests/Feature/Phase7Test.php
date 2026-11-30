<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Models\RosterShift;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use App\Services\PayrollService;
use App\Services\RosterService;
use App\Support\Tenant;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase7Test extends TestCase
{
    use RefreshDatabase;

    private const LAT = 22.5535;
    private const LNG = 88.3520;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Tenant::set(1);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function as(string $email)
    {
        return $this->actingAs($this->user($email));
    }

    /** Wipe the seeded punches/roster/leave for one person so a test starts from a known state. */
    private function clean(User $u): void
    {
        AttendanceRecord::where('user_id', $u->id)->delete();
        RosterShift::where('user_id', $u->id)->delete();
        LeaveRequest::where('user_id', $u->id)->delete();
    }

    public function test_distance_is_in_metres(): void
    {
        $this->assertSame(0, AttendanceService::distance(22.5, 88.3, 22.5, 88.3));
        $d = AttendanceService::distance(22.5000, 88.3, 22.5010, 88.3); // 0.001 degree of latitude
        $this->assertEqualsWithDelta(111, $d, 3);
    }

    public function test_clock_in_checks_location_and_flags_off_site_punches(): void
    {
        $u = $this->user('frontdesk@example.com');
        $this->clean($u);
        $this->as('frontdesk@example.com');

        $this->post('/admin/me/clock-in', ['lat' => self::LAT + 0.0003, 'lng' => self::LNG])->assertSessionHas('ok');
        $rec = AttendanceRecord::where('user_id', $u->id)->firstOrFail();
        $this->assertTrue($rec->in_on_site);
        $this->assertLessThan(150, $rec->in_distance_m);
        $this->post('/admin/me/clock-in', [])->assertSessionHas('err'); // already in
        $this->post('/admin/me/clock-out', ['lat' => self::LAT, 'lng' => self::LNG])->assertSessionHas('ok');
        $this->assertTrue($rec->fresh()->out_on_site);
        $this->post('/admin/me/clock-in', [])->assertSessionHas('err'); // one punch pair per day
        $this->post('/admin/me/clock-out', [])->assertSessionHas('err'); // not clocked in

        // Far away: allowed but flagged, and the manager is told.
        $rec->delete();
        $this->post('/admin/me/clock-in', ['lat' => 22.60, 'lng' => 88.40])->assertSessionHas('ok');
        $far = AttendanceRecord::where('user_id', $u->id)->firstOrFail();
        $this->assertFalse($far->in_on_site);
        $this->assertGreaterThan(5000, $far->in_distance_m);
        $this->assertDatabaseHas('staff_notifications', ['role' => 'manager', 'title' => 'Off-site clock-in']);

        // No location shared while the hotel has one set: flagged too.
        $far->delete();
        $this->post('/admin/me/clock-in', [])->assertSessionHas('ok');
        $this->assertFalse(AttendanceRecord::where('user_id', $u->id)->first()->in_on_site);
    }

    public function test_blocking_mode_and_hotels_without_a_location(): void
    {
        $u = $this->user('staff@example.com');
        $this->clean($u);
        $this->as('staff@example.com');
        config(['hotel.attendance_block_offsite' => true]);
        $this->post('/admin/me/clock-in', ['lat' => 22.60, 'lng' => 88.40])->assertSessionHas('err');
        $this->post('/admin/me/clock-in', [])->assertSessionHas('err');
        $this->assertSame(0, AttendanceRecord::where('user_id', $u->id)->count());
        $this->post('/admin/me/clock-in', ['lat' => self::LAT, 'lng' => self::LNG])->assertSessionHas('ok');

        config(['hotel.attendance_block_offsite' => false]);
        AttendanceRecord::where('user_id', $u->id)->delete();
        Tenant::hotel()->update(['latitude' => null, 'longitude' => null]);
        $this->post('/admin/me/clock-in', [])->assertSessionHas('ok');
        $this->assertNull(AttendanceRecord::where('user_id', $u->id)->first()->in_on_site); // nothing to compare with
    }

    public function test_lateness_is_measured_against_the_rostered_start(): void
    {
        $u = $this->user('frontdesk@example.com');
        $this->clean($u);
        RosterShift::create(['user_id' => $u->id, 'shift_date' => today()->toDateString(), 'shift' => 'morning', 'starts_at' => '07:00', 'ends_at' => '15:00']);
        Carbon::setTestNow(today()->setTime(7, 10));
        $a = AttendanceService::clockIn($u, self::LAT, self::LNG);
        $this->assertNull(AttendanceService::lateMinutes($a)); // inside the 15 minute grace
        $a->delete();
        Carbon::setTestNow(today()->setTime(7, 40));
        $b = AttendanceService::clockIn($u, self::LAT, self::LNG);
        $this->assertSame(40, AttendanceService::lateMinutes($b));
        Carbon::setTestNow(today()->setTime(15, 30));
        AttendanceService::clockOut($u, self::LAT, self::LNG);
        $this->assertEquals(7.83, AttendanceService::hours($b->fresh()));
    }

    public function test_roster_save_clear_copy_and_validation(): void
    {
        $this->as('manager@example.com');
        $u = $this->user('kitchen@example.com');
        $monday = RosterService::monday(today()->addWeeks(2));
        RosterShift::where('shift_date', '>=', $monday->toDateString())->delete();
        $d0 = $monday->toDateString();
        $d1 = $monday->copy()->addDay()->toDateString();

        $this->post('/admin/hr/roster', ['week' => $d0, 'shift' => [$u->id => [$d0 => 'evening', $d1 => 'off']]])->assertSessionHas('ok');
        $s = RosterShift::where('user_id', $u->id)->whereDate('shift_date', $d0)->firstOrFail();
        $this->assertSame(['evening', '15:00', '23:00'], [$s->shift, $s->starts_at, $s->ends_at]);
        $this->assertSame('off', RosterShift::where('user_id', $u->id)->whereDate('shift_date', $d1)->value('shift'));

        $this->post('/admin/hr/roster', ['week' => $d0, 'shift' => [$u->id => [$d0 => 'night']]]);
        $this->assertSame('night', RosterShift::where('user_id', $u->id)->whereDate('shift_date', $d0)->value('shift'));
        $this->post('/admin/hr/roster', ['week' => $d0, 'shift' => [$u->id => [$d0 => '']]]);
        $this->assertNull(RosterShift::where('user_id', $u->id)->whereDate('shift_date', $d0)->first());

        $this->post('/admin/hr/roster', ['week' => $d0, 'shift' => [$u->id => [$d0 => 'bogus']]])->assertSessionHas('err');
        $this->post('/admin/hr/roster', ['week' => $d0, 'shift' => [$u->id => [$monday->copy()->addDays(9)->toDateString() => 'morning']]])->assertSessionHas('err');
        $this->post('/admin/hr/roster', ['week' => $d0, 'shift' => [99999 => [$d0 => 'morning']]])->assertSessionHas('err');

        // Copy last week's roster (seeded) onto the empty target week.
        $target = RosterService::monday(today()->addWeek());
        RosterShift::whereBetween('shift_date', [$target->toDateString(), $target->copy()->addDays(6)->toDateString()])->delete();
        $this->post('/admin/hr/roster/copy', ['week' => $target->toDateString()])->assertSessionHas('ok');
        $this->assertGreaterThan(0, RosterShift::whereBetween('shift_date', [$target->toDateString(), $target->copy()->addDays(6)->toDateString()])->count());
        $this->get('/admin/hr/roster')->assertOk()->assertSee('Roster');
        $this->as('kitchen@example.com')->get('/admin/hr/roster')->assertForbidden();
    }

    public function test_leave_requests_balances_and_decisions(): void
    {
        $u = $this->user('kitchen@example.com');
        $this->clean($u);
        $this->as('kitchen@example.com');
        $from = today()->addDays(20);

        $this->post('/admin/me/leave', ['from_date' => $from->toDateString(), 'to_date' => $from->copy()->subDay()->toDateString(), 'type' => 'casual'])->assertSessionHas('err');
        $this->post('/admin/me/leave', ['from_date' => $from->toDateString(), 'to_date' => $from->copy()->addDays(2)->toDateString(), 'type' => 'casual', 'reason' => 'Trip'])->assertSessionHas('ok');
        $this->post('/admin/me/leave', ['from_date' => $from->copy()->addDay()->toDateString(), 'to_date' => $from->copy()->addDays(5)->toDateString(), 'type' => 'sick'])->assertSessionHas('err'); // overlaps
        $this->assertDatabaseHas('staff_notifications', ['role' => 'manager', 'title' => 'Leave request']);
        $l = LeaveRequest::where('user_id', $u->id)->firstOrFail();
        $this->assertSame(3, LeaveService::days($l));

        $this->post("/admin/hr/leave/{$l->id}/decide", ['decision' => 'approved'])->assertForbidden(); // staff cannot decide
        $this->as('manager@example.com')->post("/admin/hr/leave/{$l->id}/decide", ['decision' => 'approved'])->assertSessionHas('ok');
        $this->assertSame('approved', $l->fresh()->status);
        $this->assertSame(9, LeaveService::balance($u)['casual']['left']);
        $this->post("/admin/hr/leave/{$l->id}/decide", ['decision' => 'rejected'])->assertSessionHas('err'); // already decided
        $this->assertDatabaseHas('staff_notifications', ['user_id' => $u->id, 'title' => 'Leave approved']);

        // More days than are left: refused unless approved as unpaid.
        $big = LeaveRequest::create(['user_id' => $u->id, 'from_date' => today()->addDays(60)->toDateString(), 'to_date' => today()->addDays(75)->toDateString(), 'type' => 'casual', 'status' => 'pending']);
        $this->post("/admin/hr/leave/{$big->id}/decide", ['decision' => 'approved'])->assertSessionHas('err');
        $this->post("/admin/hr/leave/{$big->id}/decide", ['decision' => 'approved', 'as_unpaid' => 1])->assertSessionHas('ok');
        $this->assertSame('unpaid', $big->fresh()->type);
        $this->assertSame(9, LeaveService::balance($u)['casual']['left']);

        $this->get('/admin/hr/leave')->assertOk()->assertSee('Leave balance');
        $this->as('kitchen@example.com');
        $pending = LeaveRequest::create(['user_id' => $u->id, 'from_date' => today()->addDays(90)->toDateString(), 'to_date' => today()->addDays(90)->toDateString(), 'type' => 'sick', 'status' => 'pending']);
        $this->post("/admin/me/leave/{$pending->id}/cancel")->assertSessionHas('ok');
        $this->assertNull(LeaveRequest::find($pending->id));
        $other = LeaveRequest::where('user_id', '!=', $u->id)->first();
        if ($other) {
            $this->post("/admin/me/leave/{$other->id}/cancel")->assertSessionHas('err');
        }
    }

    public function test_payroll_counts_each_kind_of_day_and_computes_gross_pay(): void
    {
        $u = $this->user('housekeeping@example.com');
        $this->clean($u);
        $u->update(['monthly_salary' => 30000, 'joined_on' => null]);
        $month = today()->subMonth()->startOfMonth();
        $dim = $month->daysInMonth;

        $sundays = 0;
        $work = [];
        for ($d = $month->copy(); $d->month === $month->month; $d->addDay()) {
            $d->dayOfWeek === 0 ? $sundays++ : $work[] = $d->copy();
        }
        [$absent, $half, $paidLeave, $unpaidLeave] = [$work[0], $work[1], $work[2], $work[3]];
        $present = array_slice($work, 4);
        foreach ($present as $d) {
            AttendanceRecord::create(['user_id' => $u->id, 'work_date' => $d->toDateString(), 'clock_in' => $d->copy()->setTime(8, 0), 'clock_out' => $d->copy()->setTime(16, 30)]);
        }
        AttendanceRecord::create(['user_id' => $u->id, 'work_date' => $half->toDateString(), 'clock_in' => $half->copy()->setTime(8, 0), 'clock_out' => $half->copy()->setTime(12, 30)]);
        LeaveRequest::create(['user_id' => $u->id, 'from_date' => $paidLeave->toDateString(), 'to_date' => $paidLeave->toDateString(), 'type' => 'casual', 'status' => 'approved']);
        LeaveRequest::create(['user_id' => $u->id, 'from_date' => $unpaidLeave->toDateString(), 'to_date' => $unpaidLeave->toDateString(), 'type' => 'unpaid', 'status' => 'approved']);
        LeaveRequest::create(['user_id' => $u->id, 'from_date' => $absent->toDateString(), 'to_date' => $absent->toDateString(), 'type' => 'casual', 'status' => 'pending']); // pending leave does not excuse an absence

        $p = PayrollService::month($month);
        $row = collect($p['rows'])->firstWhere('user.id', $u->id);
        $this->assertSame($dim, $row['counted']);
        $this->assertEquals(count($present), $row['present']);
        $this->assertSame(1, $row['half']);
        $this->assertSame(1, $row['leave_paid']);
        $this->assertSame(1, $row['leave_unpaid']);
        $this->assertSame($sundays, $row['off']);
        $this->assertEquals(1.5, $row['absent']);
        $payable = count($present) + 0.5 + 1 + $sundays;
        $this->assertEquals($payable, $row['payable']);
        $this->assertEqualsWithDelta(round(30000 / $dim * $payable, 2), $row['gross'], 0.01);
        $this->assertFalse($p['in_progress']);
        $this->assertSame($dim, $row['counted'] + 0 * $dim); // every day of the month is accounted for
        $this->assertEquals($dim, $row['present'] + $row['half'] + $row['leave_paid'] + $row['leave_unpaid'] + $row['off'] + 1 /* the absent day */);

        $this->as('accounts@example.com');
        $csv = $this->get('/admin/payroll?month='.$month->format('Y-m').'&csv=1');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('content-type'));
        $this->assertStringContainsString($u->name, $csv->getContent());
        $this->get('/admin/payroll?month='.$month->format('Y-m'))->assertOk()->assertSee('Gross pay');
        $this->as('frontdesk@example.com')->get('/admin/payroll')->assertForbidden();
        $this->as('kitchen@example.com')->get('/admin/payroll')->assertForbidden();
    }

    public function test_payroll_ignores_future_days_and_days_before_joining(): void
    {
        $u = $this->user('staff@example.com');
        $this->clean($u);
        $u->update(['monthly_salary' => 31000, 'joined_on' => today()->startOfMonth()->addDays(9)->toDateString()]);
        $p = PayrollService::month(today());
        $row = collect($p['rows'])->firstWhere('user.id', $u->id);
        $expected = max(0, today()->day - 9); // joined on the 10th, counted up to today
        $this->assertSame($expected, $row['counted']);
        $this->assertSame(today()->month === $p['month']->month && ! today()->isLastOfMonth(), $p['in_progress']);
    }

    public function test_manager_screens_location_and_attendance_corrections(): void
    {
        $this->as('manager@example.com');
        foreach (['/admin/hr', '/admin/hr/roster', '/admin/hr/attendance', '/admin/hr/leave', '/admin/payroll', '/admin/r/users'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/admin/hr/location', ['latitude' => 22.57, 'longitude' => 88.36, 'attendance_radius_m' => 200])->assertSessionHas('ok');
        $this->assertEquals(200, Tenant::hotel()->fresh()->attendance_radius_m);
        $this->post('/admin/hr/location', ['latitude' => 200, 'longitude' => 88, 'attendance_radius_m' => 200])->assertSessionHasErrors('latitude');
        $this->post('/admin/hr/location', ['latitude' => 22.5, 'attendance_radius_m' => 200])->assertSessionHasErrors('longitude');
        $this->post('/admin/hr/location', ['attendance_radius_m' => 200])->assertSessionHas('ok'); // clears it
        $this->assertNull(Tenant::hotel()->fresh()->latitude);

        $u = $this->user('kitchen@example.com');
        $this->clean($u);
        $rec = AttendanceRecord::create(['user_id' => $u->id, 'work_date' => today()->subDay()->toDateString(), 'clock_in' => today()->subDay()->setTime(15, 5)]);
        $this->post("/admin/hr/attendance/{$rec->id}/correct", ['clock_out' => '23:10'])->assertSessionHasErrors('reason');
        $this->post("/admin/hr/attendance/{$rec->id}/correct", ['clock_out' => '23:10', 'reason' => 'Forgot to clock out'])->assertSessionHas('ok');
        $this->assertEquals(8.08, AttendanceService::hours($rec->fresh()));
        $this->assertStringContainsString('Forgot to clock out', $rec->fresh()->note);
        $this->assertDatabaseHas('activity_logs', ['action' => 'attendance.corrected']);

        $this->post('/admin/hr/attendance', ['user_id' => $u->id, 'date' => today()->subDays(2)->toDateString(), 'clock_in' => '15:00', 'clock_out' => '23:00', 'reason' => 'Phone was dead'])->assertSessionHas('ok');
        $this->assertSame(2, AttendanceRecord::where('user_id', $u->id)->count());
        $this->post('/admin/hr/attendance', ['user_id' => $u->id, 'date' => today()->addDay()->toDateString(), 'clock_in' => '15:00', 'reason' => 'x'])->assertSessionHasErrors('date');
        $this->get('/admin/hr/attendance?date='.today()->subDay()->toDateString())->assertOk()->assertSee($u->name);
    }

    public function test_staff_app_shows_my_day_with_clock_and_leave_forms(): void
    {
        $u = $this->user('kitchen@example.com');
        $this->clean($u);
        RosterShift::create(['user_id' => $u->id, 'shift_date' => today()->toDateString(), 'shift' => 'evening', 'starts_at' => '15:00', 'ends_at' => '23:00']);
        $this->as('kitchen@example.com')->get('/staff')->assertOk()->assertSee('My day')->assertSee('Evening')->assertSee('Clock in')->assertSee('Ask for leave');
        $this->post('/admin/me/clock-in', ['lat' => self::LAT, 'lng' => self::LNG]);
        $this->get('/staff')->assertOk()->assertSee('Clock out');
        $this->as('owner@example.com')->get('/staff')->assertOk()->assertDontSee('My day');
    }
}
