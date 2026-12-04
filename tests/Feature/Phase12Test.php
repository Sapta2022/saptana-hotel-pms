<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\NightAudit;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationAddon;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Database\Seeders\Phase12Seeder;
use Database\Seeders\Phase13Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The demo history: it must add believable past business without breaking anything the demo already had. */
class Phase12Test extends TestCase
{
    use RefreshDatabase;

    public function test_demo_history_fills_every_corner_and_shows_no_licence_options(): void
    {
        $this->seed(DemoSeeder::class); // skipped in tests: the demo history is added on purpose below
        Tenant::set(1);
        $before = Reservation::query()->count();
        $this->seed(Phase12Seeder::class);
        $this->seed(Phase13Seeder::class);
        Tenant::set(1);

        $this->assertGreaterThan($before + 40, Reservation::query()->count());
        $this->assertGreaterThan(20, Invoice::query()->count());
        $this->assertGreaterThan(20, Expense::query()->count());
        $this->assertGreaterThan(0, NightAudit::query()->count());
        $this->assertGreaterThan(0, ReservationAddon::query()->count());
        $this->assertGreaterThan(0.0, (float) Payment::query()->sum('amount'));
        $this->assertSame(0, Reservation::query()->where('status', 'checked_out')->whereNull('checked_out_at')->count());

        $owner = User::where('email', 'owner@example.com')->firstOrFail();
        $this->actingAs($owner)->get('/admin')->assertOk();
        $this->get('/admin/night-audit')->assertOk()->assertSee('Past audits');
        $this->get('/admin/reports')->assertOk();
        $this->get('/admin/chain')->assertOk()->assertDontSee('Plans')->assertDontSee('Subscription')->assertDontSee('Invoices (CSV)');
    }
}
