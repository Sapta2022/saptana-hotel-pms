<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Company;
use App\Models\FolioItem;
use App\Models\NightAudit;
use App\Models\Reservation;
use App\Models\User;
use App\Services\FolioService;
use App\Services\FrontDesk;
use App\Support\CompanyLedger;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase4Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Tenant::set(1);
    }

    private function as(string $email)
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    private function inHouse(): Reservation
    {
        return Reservation::where('status', 'checked_in')->orderBy('id')->firstOrFail();
    }

    private function charge(Reservation $r, array $over = []): FolioItem
    {
        return FolioService::post($r, $over + ['category' => 'restaurant', 'description' => 'Dinner', 'quantity' => 2, 'unit_price' => 500, 'tax_rate' => 5]);
    }

    public function test_folio_posting_changes_balance_and_void_keeps_the_record(): void
    {
        $this->as('frontdesk@example.com');
        $r = $this->inHouse();
        $before = $r->balance();

        $this->post("/admin/reservations/{$r->id}/folio", ['category' => 'laundry', 'description' => 'Laundry', 'quantity' => 1, 'unit_price' => 200, 'tax_rate' => 18])->assertSessionHas('ok');
        $item = FolioItem::where('reservation_id', $r->id)->where('description', 'Laundry')->firstOrFail();
        $this->assertEquals(236.00, (float) $item->total);
        $this->assertEqualsWithDelta($before + 236, $r->fresh()->balance(), 0.01);
        $this->get("/admin/reservations/{$r->id}/folio")->assertOk()->assertSee('Laundry');

        $this->post("/admin/folio-items/{$item->id}/void", ['reason' => 'Posted to wrong room'])->assertSessionHas('ok');
        $this->assertTrue((bool) $item->fresh()->voided);
        $this->assertDatabaseHas('folio_items', ['id' => $item->id, 'void_reason' => 'Posted to wrong room']);
        $this->assertEqualsWithDelta($before, $r->fresh()->balance(), 0.01);
        $this->post("/admin/folio-items/{$item->id}/void", [])->assertSessionHasErrors('reason');
    }

    public function test_charges_only_go_to_checked_in_guests_and_housekeeping_is_blocked(): void
    {
        $this->as('frontdesk@example.com');
        $count = FolioItem::count();
        $pending = Reservation::whereIn('status', ['confirmed', 'pending'])->firstOrFail();
        $this->post("/admin/reservations/{$pending->id}/folio", ['category' => 'other', 'description' => 'x', 'quantity' => 1, 'unit_price' => 10])->assertSessionHas('err');
        $this->assertSame($count, FolioItem::count()); // nothing was posted

        $this->as('housekeeping@example.com')->get('/admin/reservations/'.$this->inHouse()->id.'/folio')->assertForbidden();
    }

    public function test_split_bills_issue_one_invoice_per_bill(): void
    {
        $this->as('manager@example.com');
        $r = $this->inHouse();
        $this->charge($r, ['split_no' => 2, 'description' => 'Guest dinner']);
        $this->charge($r, ['split_no' => 1, 'description' => 'Company dinner']);
        $f2 = FolioItem::where('description', 'Guest dinner')->first();

        $this->assertSame([1, 2], FolioService::splits($r));
        $this->post("/admin/folio-items/{$f2->id}/move", ['split_no' => 3])->assertSessionHas('ok');
        $this->assertSame(3, $f2->fresh()->split_no);
        $this->post("/admin/folio-items/{$f2->id}/move", ['split_no' => 2]);

        $this->post("/admin/reservations/{$r->id}/folio/invoice/1", [])->assertRedirect();
        $this->post("/admin/reservations/{$r->id}/folio/invoice/2", ['bill_to_name' => 'Mr Guest Personal'])->assertRedirect();
        $invoices = $r->invoices()->where('status', 'issued')->orderBy('split_no')->get();
        $this->assertCount(2, $invoices);
        $this->assertNotSame($invoices[0]->number, $invoices[1]->number);
        $this->assertSame('Mr Guest Personal', $invoices[1]->bill_to_name);
        $this->assertEqualsWithDelta($r->fresh()->billTotal(), $invoices->sum('grand_total'), 0.05);
        $this->assertNotNull($f2->fresh()->invoice_id);

        // Invoiced bill is closed to new charges and to voids.
        $this->post("/admin/reservations/{$r->id}/folio", ['category' => 'other', 'description' => 'late', 'quantity' => 1, 'unit_price' => 50, 'split_no' => 2])->assertSessionHas('err');
        $this->post("/admin/folio-items/{$f2->id}/void", ['reason' => 'x'])->assertSessionHas('err');
    }

    public function test_company_credit_limit_ledger_and_settlement(): void
    {
        $this->as('frontdesk@example.com');
        $co = Company::where('name', 'Eastern Tech Pvt Ltd')->first();
        $co->update(['credit_limit' => 1000]);
        $r = $this->inHouse();
        $r->update(['company_id' => $co->id]);
        $bal = $r->fresh()->balance();
        $owedBefore = CompanyLedger::outstanding($co); // demo data already has a company balance
        $this->assertGreaterThan(1000, $bal);

        $this->post("/admin/reservations/{$r->id}/check-out", ['charge_to_company' => 1])->assertSessionHas('err');
        $this->assertSame('checked_in', $r->fresh()->status);

        $co->update(['credit_limit' => 500000]);
        $this->post("/admin/reservations/{$r->id}/check-out", ['charge_to_company' => 1])->assertRedirect();
        $this->assertSame('checked_out', $r->fresh()->status);
        $this->assertEqualsWithDelta($owedBefore + $bal, CompanyLedger::outstanding($co), 0.01);
        $this->assertEqualsWithDelta(0, $r->fresh()->balance(), 0.01);

        $this->get('/admin/company-accounts')->assertOk()->assertSee('Eastern Tech');
        $this->get("/admin/company-accounts/{$co->id}")->assertOk();
        $this->post("/admin/company-accounts/{$co->id}/settle", ['amount' => 100, 'method' => 'bank', 'reference' => 'UTR1'])->assertSessionHas('ok');
        $this->assertEqualsWithDelta($owedBefore + $bal - 100, CompanyLedger::outstanding($co), 0.01);
        $this->assertEqualsWithDelta(0, $r->fresh()->balance(), 0.01); // settlement never touches the guest bill
        $this->post("/admin/company-accounts/{$co->id}/settle", ['amount' => 99999999, 'method' => 'bank'])->assertSessionHas('err');
    }

    public function test_cash_shift_tracks_expected_cash_and_difference(): void
    {
        $this->as('frontdesk@example.com');
        $this->post('/admin/cash/open', ['opening_cash' => 1000])->assertSessionHas('ok');
        $this->post('/admin/cash/open', ['opening_cash' => 1000])->assertSessionHas('err');
        $shift = CashShift::whereNull('closed_at')->firstOrFail();

        $r = $this->inHouse();
        $this->post("/admin/reservations/{$r->id}/payments", ['amount' => 500, 'method' => 'cash', 'type' => 'payment']);
        $this->post("/admin/reservations/{$r->id}/payments", ['amount' => 300, 'method' => 'upi', 'type' => 'payment']); // not cash
        $this->post("/admin/reservations/{$r->id}/payments", ['amount' => 100, 'method' => 'cash', 'type' => 'refund']);
        $this->assertEquals(1400.0, \App\Http\Controllers\Admin\CashShiftController::expected($shift));
        $this->get('/admin/cash')->assertOk();

        $this->post("/admin/cash/{$shift->id}/close", ['counted_cash' => 1350])->assertRedirect();
        $shift->refresh();
        $this->assertNotNull($shift->closed_at);
        $this->assertEquals(1400.0, (float) $shift->expected_cash);
        $this->assertEquals(-50.0, (float) $shift->difference);
        $this->get("/admin/cash/{$shift->id}")->assertOk();
        $this->post("/admin/cash/{$shift->id}/close", ['counted_cash' => 1])->assertStatus(422);
    }

    public function test_night_audit_locks_the_day_and_can_mark_no_shows(): void
    {
        $this->as('manager@example.com');
        $r = $this->inHouse();
        $item = $this->charge($r);
        $arrival = Reservation::where('status', 'confirmed')->where('check_in', today()->toDateString())->firstOrFail();
        $this->assertSame(today()->toDateString(), FolioService::businessDate()->toDateString());
        $this->get('/admin/night-audit')->assertOk()->assertSee('Night audit');

        $this->post('/admin/night-audit', ['mark_no_shows' => 1])->assertRedirect();
        $audit = NightAudit::firstOrFail();
        $this->assertSame(today()->toDateString(), $audit->business_date->toDateString());
        $this->assertArrayHasKey('total_revenue', $audit->summary);
        $this->assertSame('no_show', $arrival->fresh()->status);

        $this->assertSame(today()->addDay()->toDateString(), FolioService::businessDate()->toDateString());
        $this->assertTrue(FolioService::isLocked(today()));
        $this->post("/admin/folio-items/{$item->id}/void", ['reason' => 'late fix'])->assertSessionHas('err'); // day is closed
        $later = $this->charge($r, ['description' => 'After audit']);
        $this->assertSame(today()->addDay()->toDateString(), $later->posted_on->toDateString());

        $this->post('/admin/night-audit')->assertSessionHas('err'); // tomorrow has not started
        $this->get("/admin/night-audit/{$audit->id}")->assertOk();

        // Only the owner can reopen.
        $this->post("/admin/night-audit/{$audit->id}/reopen", ['reason' => 'Mistake'])->assertForbidden();
        $this->as('owner@example.com')->post("/admin/night-audit/{$audit->id}/reopen", ['reason' => 'Mistake'])->assertRedirect();
        $this->assertSame(0, NightAudit::count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'audit.reopened']);
    }

    public function test_reports_run_and_export_csv_with_role_checks(): void
    {
        $this->as('manager@example.com');
        $this->charge($this->inHouse());
        foreach (array_keys(\App\Services\ReportService::REPORTS) as $key) {
            $this->get('/admin/reports?report='.$key.'&from='.today()->subDays(7)->toDateString().'&to='.today()->addDays(3)->toDateString())->assertOk();
            $csv = $this->get('/admin/reports?csv=1&report='.$key.'&from='.today()->subDays(7)->toDateString().'&to='.today()->toDateString());
            $csv->assertOk();
            $this->assertStringContainsString('text/csv', $csv->headers->get('content-type'));
        }

        $day = \App\Services\ReportService::day(today());
        $this->assertGreaterThan(0, $day['rooms_occupied']);
        $this->assertGreaterThan(0, $day['extras_revenue']);
        $this->assertSame(round($day['rooms_occupied'] ? $day['room_revenue'] / $day['rooms_occupied'] : 0, 2), $day['adr']);

        $this->as('accounts@example.com')->get('/admin/reports')->assertOk();
        $this->as('accounts@example.com')->get('/admin/night-audit')->assertOk();
        $this->as('frontdesk@example.com')->get('/admin/reports')->assertForbidden();
        $this->as('housekeeping@example.com')->get('/admin/night-audit')->assertForbidden();
        $this->as('housekeeping@example.com')->get('/admin/cash')->assertForbidden();
    }

    public function test_balance_without_company_still_blocks_checkout(): void
    {
        $this->as('frontdesk@example.com');
        $r = $this->inHouse();
        $this->charge($r);
        $this->expectException(\RuntimeException::class);
        FrontDesk::checkOut($r->fresh());
    }
}
