<?php

namespace Tests\Feature;

use App\Models\BanquetEvent;
use App\Models\BanquetHall;
use App\Models\Expense;
use App\Models\FolioItem;
use App\Models\Invoice;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\Recipe;
use App\Models\Reservation;
use App\Models\SpaBooking;
use App\Models\SpaTreatment;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\BanquetService;
use App\Services\PayablesService;
use App\Services\RecipeService;
use App\Services\SpaService;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class Phase11Test extends TestCase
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

    private function event(array $o = []): BanquetEvent
    {
        $hall = BanquetHall::where('name', 'Garden Lawn')->first();

        return BanquetService::save(null, $o + ['client_name' => 'Test Client', 'hall_id' => $hall->id, 'type' => 'wedding', 'event_date' => today()->addDays(40)->toDateString(), 'start_time' => '18:00', 'end_time' => '23:00',
            'guests' => 100, 'hall_rent' => 10000, 'plate_rate' => 500, 'hall_gst' => 18, 'food_gst' => 18]);
    }

    // ---------- departments and access ----------

    public function test_spa_and_banquet_departments_exist_with_their_own_logins_and_workspaces(): void
    {
        $this->assertSame(3, \App\Models\Department::where('profile', 'spa')->first()->users()->count());
        $this->assertSame(2, \App\Models\Department::where('profile', 'banquet')->first()->users()->count());
        $this->as('spa@example.com')->followingRedirects()->get('/admin')->assertOk()->assertSee('Spa workspace');
        $this->as('banquet@example.com')->followingRedirects()->get('/admin')->assertOk()->assertSee('Banquets &amp; events workspace', false);
    }

    public function test_each_department_sees_only_its_own_new_modules(): void
    {
        foreach ([
            'spa@example.com' => ['admin.spa.index' => 200, 'admin.banquet.index' => 403, 'admin.payables.index' => 403, 'admin.recipes.index' => 403],
            'banquet@example.com' => ['admin.banquet.index' => 200, 'admin.spa.index' => 403, 'admin.payables.index' => 403],
            'accounts@example.com' => ['admin.payables.index' => 200, 'admin.banquet.index' => 200, 'admin.spa.index' => 403, 'admin.recipes.index' => 200],
            'store@example.com' => ['admin.payables.index' => 200, 'admin.recipes.index' => 200, 'admin.banquet.index' => 403],
            'kitchen@example.com' => ['admin.recipes.index' => 200, 'admin.payables.index' => 403, 'admin.spa.index' => 403],
            'waiter@example.com' => ['admin.recipes.index' => 403, 'admin.banquet.index' => 403, 'admin.spa.index' => 403],
            'frontdesk@example.com' => ['admin.spa.index' => 200, 'admin.banquet.index' => 200, 'admin.payables.index' => 403],
            'owner@example.com' => ['admin.spa.index' => 200, 'admin.banquet.index' => 200, 'admin.payables.index' => 200, 'admin.recipes.index' => 200],
        ] as $email => $routes) {
            $this->as($email);
            foreach ($routes as $route => $code) {
                $this->get(route($route))->assertStatus($code, $email.' '.$route);
            }
        }
    }

    public function test_every_new_screen_opens_for_the_owner(): void
    {
        $this->as('owner@example.com');
        $ev = BanquetEvent::first();
        $sp = SpaBooking::first();
        $sup = Supplier::first();
        $item = MenuItem::where('name', 'Chicken Biryani')->first();
        foreach ([route('admin.banquet.index'), route('admin.banquet.index', ['show' => 'all']), route('admin.banquet.create'), route('admin.banquet.show', $ev), route('admin.banquet.edit', $ev), route('admin.spa.index'),
            route('admin.spa.create'), route('admin.spa.show', $sp), route('admin.payables.index'), route('admin.payables.supplier', $sup), route('admin.recipes.index'), route('admin.recipes.edit', $item),
            route('admin.resource.index', 'banquet-halls'), route('admin.resource.index', 'spa-treatments'), route('admin.resource.create', 'suppliers')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin')->assertOk()->assertSee('Spa &amp; Wellness', false)->assertSee('Banquets &amp; Events', false);
    }

    // ---------- banquets ----------

    public function test_a_hall_cannot_be_held_twice_for_overlapping_times_but_other_halls_and_times_are_fine(): void
    {
        $a = $this->event();
        BanquetService::setStatus($a, 'confirmed');
        $b = $this->event(['client_name' => 'Second']);
        $this->expectExceptionMessage($a->number);
        try {
            BanquetService::setStatus($b, 'tentative');
        } finally {
            $this->assertSame('enquiry', $b->fresh()->status);
        }
    }

    public function test_non_overlapping_times_on_the_same_day_and_other_halls_can_both_be_held(): void
    {
        $a = $this->event(['start_time' => '09:00', 'end_time' => '14:00']);
        BanquetService::setStatus($a, 'confirmed');
        $b = $this->event(['start_time' => '14:00', 'end_time' => '20:00']); // back to back is fine
        BanquetService::setStatus($b, 'confirmed');
        $c = $this->event(['hall_id' => BanquetHall::where('name', 'Boardroom')->value('id'), 'start_time' => '10:00', 'end_time' => '13:00']);
        BanquetService::setStatus($c, 'confirmed');
        $this->assertSame(3, BanquetEvent::whereIn('status', ['confirmed'])->whereDate('event_date', $a->event_date)->count());
    }

    public function test_banquet_quote_gst_advance_balance_and_invoice(): void
    {
        $e = $this->event(['guests' => 100, 'hall_rent' => 10000, 'plate_rate' => 500]);
        // 10,000 + 50,000 = 60,000 + 18% = 70,800
        $this->assertEqualsWithDelta(60000, (float) $e->subtotal, 0.01);
        $this->assertEqualsWithDelta(10800, (float) $e->tax_total, 0.01);
        $this->assertEqualsWithDelta(70800, (float) $e->total, 0.01);
        BanquetService::setStatus($e, 'confirmed');
        $adv = BanquetService::receive($e->fresh(), 20000, 'upi', 'UPI1');
        $this->assertSame('advance', $adv->type);
        $this->assertEqualsWithDelta(50800, $e->fresh()->balance(), 0.01);
        try {
            BanquetService::receive($e->fresh(), 60000, 'cash');
            $this->fail('Should not take more than the balance');
        } catch (\RuntimeException $x) {
            $this->assertStringContainsString('balance', strtolower($x->getMessage()));
        }
        BanquetService::invoice($e->fresh());
        $e = $e->fresh();
        $this->assertMatchesRegularExpression('#^BQ/\d{4}-\d{2}/\d{4}$#', $e->invoice_no);
        // prices are frozen once invoiced
        $this->expectException(\RuntimeException::class);
        BanquetService::save($e, ['client_name' => 'Test Client', 'hall_id' => $e->hall_id, 'type' => 'wedding', 'event_date' => $e->event_date->toDateString(), 'start_time' => '18:00', 'end_time' => '23:00', 'guests' => 100, 'hall_rent' => 1, 'plate_rate' => 1, 'hall_gst' => 18, 'food_gst' => 18]);
    }

    public function test_banquet_screens_workflow_and_pdf(): void
    {
        $this->as('banquet@example.com');
        $hall = BanquetHall::first();
        $this->post(route('admin.banquet.store'), ['client_name' => 'Screen Client', 'hall_id' => $hall->id, 'type' => 'birthday', 'event_date' => today()->addDays(60)->toDateString(), 'start_time' => '19:00', 'end_time' => '22:00',
            'guests' => 50, 'hall_rent' => 5000, 'plate_rate' => 400, 'hall_gst' => 18, 'food_gst' => 18, 'extra' => [['description' => 'Balloons', 'quantity' => 1, 'unit_price' => 2000, 'gst_rate' => 18]]])->assertRedirect();
        $e = BanquetEvent::where('client_name', 'Screen Client')->firstOrFail();
        $this->get(route('admin.banquet.show', $e))->assertOk()->assertSee('Balloons');
        $this->post(route('admin.banquet.status', [$e, 'confirmed']))->assertSessionHas('ok');
        $this->post(route('admin.banquet.pay', $e), ['amount' => 5000, 'method' => 'cash'])->assertSessionHas('ok');
        $this->post(route('admin.banquet.invoice', $e))->assertSessionHas('ok');
        $pdf = $this->get(route('admin.banquet.pdf', $e));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->post(route('admin.banquet.pay', $e), ['amount' => 1000, 'method' => 'cash', 'refund' => 1])->assertSessionHas('ok');
        $this->assertEqualsWithDelta(4000, $e->fresh()->paid(), 0.01);
        $this->assertSame(2, Payment::where('banquet_event_id', $e->id)->count());
    }

    public function test_a_cancelled_event_releases_the_hall(): void
    {
        $a = $this->event();
        BanquetService::setStatus($a, 'confirmed');
        BanquetService::setStatus($a->fresh(), 'cancelled');
        $b = $this->event(['client_name' => 'Next']);
        BanquetService::setStatus($b, 'confirmed');
        $this->assertSame('confirmed', $b->fresh()->status);
    }

    // ---------- spa ----------

    private function checkedIn(): Reservation
    {
        return Reservation::where('status', 'checked_in')->whereNotNull('room_id')->firstOrFail();
    }

    public function test_spa_booking_for_a_guest_can_go_on_the_room_bill(): void
    {
        $this->as('spa@example.com');
        $res = $this->checkedIn();
        $t = SpaTreatment::where('name', 'like', 'Aroma%')->first();
        $th = User::where('email', 'therapist2@example.com')->first();
        $b = SpaService::book(['kind' => 'guest', 'room_id' => $res->room_id, 'treatment_id' => $t->id, 'therapist_id' => $th->id, 'starts_at' => today()->addDays(2)->setTime(10, 0)->toDateTimeString()]);
        $this->assertEqualsWithDelta(3800 * 1.18, (float) $b->total, 0.01);
        $this->assertSame($b->starts_at->copy()->addMinutes(90)->toDateTimeString(), $b->ends_at->toDateTimeString());
        try {
            SpaService::setStatus($b, 'completed');
            $this->fail('Needs charging first');
        } catch (\RuntimeException $x) {
            $this->assertStringContainsString('Charge', $x->getMessage());
        }
        $before = FolioItem::where('reservation_id', $res->id)->where('category', 'spa')->count();
        SpaService::charge($b);
        $this->assertSame($before + 1, FolioItem::where('reservation_id', $res->id)->where('category', 'spa')->count());
        SpaService::setStatus($b->fresh(), 'completed');
        $this->assertSame('completed', $b->fresh()->status);
        $this->expectException(\RuntimeException::class);
        SpaService::charge($b->fresh()); // already charged
    }

    public function test_a_therapist_cannot_be_double_booked_and_a_room_is_needed_for_guests(): void
    {
        $th = User::where('email', 'therapist@example.com')->first();
        $t = SpaTreatment::where('name', 'like', 'Swedish%')->first();
        $at = today()->addDays(3)->setTime(15, 0);
        SpaService::book(['kind' => 'walk_in', 'customer_name' => 'A', 'treatment_id' => $t->id, 'therapist_id' => $th->id, 'starts_at' => $at->toDateTimeString()]);
        try {
            SpaService::book(['kind' => 'walk_in', 'customer_name' => 'B', 'treatment_id' => $t->id, 'therapist_id' => $th->id, 'starts_at' => $at->copy()->addMinutes(30)->toDateTimeString()]);
            $this->fail('Therapist is busy');
        } catch (\RuntimeException $x) {
            $this->assertStringContainsString('busy', $x->getMessage());
        }
        SpaService::book(['kind' => 'walk_in', 'customer_name' => 'C', 'treatment_id' => $t->id, 'therapist_id' => $th->id, 'starts_at' => $at->copy()->addMinutes(60)->toDateTimeString()]); // back to back
        $this->expectException(\RuntimeException::class);
        SpaService::book(['kind' => 'guest', 'treatment_id' => $t->id, 'starts_at' => $at->toDateTimeString()]);
    }

    public function test_walk_in_pays_at_the_counter_and_screens_work(): void
    {
        $this->as('spa@example.com');
        $t = SpaTreatment::first();
        $this->post(route('admin.spa.store'), ['kind' => 'walk_in', 'customer_name' => 'Counter Customer', 'treatment_id' => $t->id, 'starts_at' => today()->addDays(4)->setTime(12, 0)->format('Y-m-d\TH:i')])->assertRedirect();
        $b = SpaBooking::where('customer_name', 'Counter Customer')->firstOrFail();
        $this->post(route('admin.spa.status', [$b, 'in_progress']))->assertSessionHas('ok');
        $this->post(route('admin.spa.charge', $b), ['payment_method' => 'upi'])->assertSessionHas('ok');
        $this->assertSame(1, Payment::where('spa_booking_id', $b->id)->count());
        $this->post(route('admin.spa.status', [$b, 'completed']))->assertSessionHas('ok');
        $this->get(route('admin.spa.index', ['date' => $b->starts_at->toDateString()]))->assertOk()->assertSee('Counter Customer', false);
    }

    public function test_a_therapist_sees_only_their_own_bookings(): void
    {
        $mine = User::where('email', 'therapist@example.com')->first();
        $other = User::where('email', 'therapist2@example.com')->first();
        $t = SpaTreatment::first();
        $at = today()->addDays(5)->setTime(11, 0);
        SpaService::book(['kind' => 'walk_in', 'customer_name' => 'Mine Only', 'treatment_id' => $t->id, 'therapist_id' => $mine->id, 'starts_at' => $at->toDateTimeString()]);
        SpaService::book(['kind' => 'walk_in', 'customer_name' => 'Theirs Only', 'treatment_id' => $t->id, 'therapist_id' => $other->id, 'starts_at' => $at->toDateTimeString()]);
        $this->actingAs($mine)->get(route('admin.spa.index', ['date' => $at->toDateString()]))->assertOk()->assertSee('Mine Only')->assertDontSee('Theirs Only');
        $this->as('spa@example.com')->get(route('admin.spa.index', ['date' => $at->toDateString()]))->assertOk()->assertSee('Mine Only')->assertSee('Theirs Only');
    }

    // ---------- supplier payments ----------

    public function test_bills_payments_ageing_and_the_ledger_agree(): void
    {
        $s = Supplier::create(['name' => 'Ledger Test Co', 'credit_days' => 30, 'opening_balance' => 1000]);
        $b1 = PayablesService::addBill(['supplier_id' => $s->id, 'bill_no' => 'A1', 'bill_date' => today()->subDays(70)->toDateString(), 'amount' => 5000]);
        $b2 = PayablesService::addBill(['supplier_id' => $s->id, 'bill_no' => 'A2', 'bill_date' => today()->subDays(5)->toDateString(), 'amount' => 3000]);
        $this->assertEqualsWithDelta(9000, PayablesService::balance($s), 0.01); // 1000 + 5000 + 3000
        $this->assertSame(today()->subDays(40)->toDateString(), $b1->due_date->toDateString());
        $row = collect(PayablesService::ageing())->firstWhere(fn ($r) => $r['supplier']->id === $s->id);
        $this->assertEqualsWithDelta(1000 + 3000, $row['current'], 0.01);
        $this->assertEqualsWithDelta(5000, $row['d60'], 0.01); // due 40 days ago
        // paying more than a bill's balance is refused
        try {
            PayablesService::pay(['supplier_id' => $s->id, 'supplier_bill_id' => $b2->id, 'amount' => 3500, 'method' => 'bank', 'paid_on' => today()->toDateString()]);
            $this->fail('Over-payment');
        } catch (\RuntimeException $x) {
            $this->assertStringContainsString('left to pay', $x->getMessage());
        }
        // no bill chosen: oldest first, remainder stays on account
        PayablesService::pay(['supplier_id' => $s->id, 'amount' => 6000, 'method' => 'bank', 'paid_on' => today()->toDateString(), 'reference' => 'UTR1']);
        $this->assertEqualsWithDelta(0, $b1->fresh()->outstanding(), 0.01);
        $this->assertEqualsWithDelta(2000, $b2->fresh()->outstanding(), 0.01);
        $this->assertEqualsWithDelta(3000, PayablesService::balance($s), 0.01);
        $ledger = PayablesService::ledger($s);
        $this->assertEqualsWithDelta(3000, end($ledger)['balance'], 0.01);
        // each payment shows up in Expenses once
        $this->assertSame(1, Expense::where('category', 'vendor')->where('paid_to', 'Ledger Test Co')->count());
        $this->assertEqualsWithDelta(6000, (float) Expense::where('category', 'vendor')->where('paid_to', 'Ledger Test Co')->sum('amount'), 0.01);
    }

    public function test_a_payment_beyond_what_is_owed_stays_on_account_and_duplicates_are_refused(): void
    {
        $s = Supplier::create(['name' => 'Advance Co', 'credit_days' => 10]);
        PayablesService::addBill(['supplier_id' => $s->id, 'bill_no' => 'X', 'bill_date' => today()->toDateString(), 'amount' => 1000]);
        PayablesService::pay(['supplier_id' => $s->id, 'amount' => 1500, 'method' => 'cash', 'paid_on' => today()->toDateString()]);
        $this->assertEqualsWithDelta(-500, PayablesService::balance($s), 0.01);
        $this->assertEqualsWithDelta(500, PayablesService::advance($s), 0.01);
        $this->expectExceptionMessage('already recorded');
        PayablesService::addBill(['supplier_id' => $s->id, 'bill_no' => 'X', 'bill_date' => today()->toDateString(), 'amount' => 10]);
    }

    public function test_payables_screens_and_statement_pdf(): void
    {
        $this->as('accounts@example.com');
        $s = Supplier::where('name', 'Fresh Farm Foods')->firstOrFail();
        $this->get(route('admin.payables.index'))->assertOk()->assertSee('Fresh Farm Foods');
        $this->post(route('admin.payables.bill', $s), ['bill_no' => 'NEW-1', 'bill_date' => today()->toDateString(), 'amount' => 4200])->assertSessionHas('ok');
        $bill = SupplierBill::where('bill_no', 'NEW-1')->firstOrFail();
        $this->post(route('admin.payables.pay', $s), ['amount' => 4200, 'method' => 'upi', 'paid_on' => today()->toDateString(), 'supplier_bill_id' => $bill->id])->assertSessionHas('ok');
        $this->assertEqualsWithDelta(0, $bill->fresh()->outstanding(), 0.01);
        $this->post(route('admin.payables.bill.cancel', $bill))->assertSessionHas('err'); // already paid against
        $pdf = $this->get(route('admin.payables.statement', $s));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    // ---------- recipes ----------

    public function test_recipe_cost_per_portion_and_food_cost_percent(): void
    {
        $m = MenuItem::where('name', 'Steamed Rice')->first();
        $rice = StockItem::where('name', 'Basmati rice')->first();
        $r = RecipeService::save($m, 5, [['stock_item_id' => $rice->id, 'quantity' => 0.5, 'waste_percent' => 0]]);
        $this->assertEqualsWithDelta(0.5 * (float) $rice->last_cost / 5, RecipeService::costPerPortion($r), 0.01);
        $row = collect(RecipeService::report())->firstWhere(fn ($x) => $x['item']->id === $m->id);
        $this->assertEqualsWithDelta(round(RecipeService::costPerPortion($r) / 120 * 100, 1), $row['pct'], 0.1);
        $this->expectExceptionMessage('ingredient');
        RecipeService::save($m, 5, [['stock_item_id' => null, 'quantity' => 0]]);
    }

    public function test_cooking_a_batch_takes_stock_out_and_a_shortage_changes_nothing(): void
    {
        $this->as('kitchen@example.com');
        $m = MenuItem::where('name', 'Chicken Biryani')->first();
        $r = Recipe::where('menu_item_id', $m->id)->firstOrFail();
        $rice = StockItem::where('name', 'Basmati rice')->first();
        $chicken = StockItem::where('name', 'Chicken')->first();
        $rice0 = (float) $rice->qty;
        $chicken0 = (float) $chicken->qty;
        RecipeService::produce($r, 8); // 2x the recipe of 4 portions
        $this->assertEqualsWithDelta($rice0 - 1.6, (float) $rice->fresh()->qty, 0.01);
        $this->assertEqualsWithDelta($chicken0 - 2.2, (float) $chicken->fresh()->qty, 0.01); // 1 kg + 10% waste, twice
        $rice1 = (float) $rice->fresh()->qty;
        try {
            RecipeService::produce($r, 4000);
            $this->fail('Not enough stock');
        } catch (\RuntimeException $x) {
            $this->assertEqualsWithDelta($rice1, (float) $rice->fresh()->qty, 0.001); // nothing taken
        }
    }

    public function test_recipe_screens(): void
    {
        $this->as('kitchen@example.com');
        $m = MenuItem::where('name', 'Mishti Doi')->first();
        $milk = StockItem::first();
        $this->post(route('admin.recipes.save', $m), ['portions' => 4, 'lines' => [['stock_item_id' => $milk->id, 'quantity' => 1, 'waste_percent' => 5]]])->assertRedirect(route('admin.recipes.edit', $m));
        $this->get(route('admin.recipes.index'))->assertOk()->assertSee('Mishti Doi');
        $this->assertSame(1, Recipe::where('menu_item_id', $m->id)->count());
    }

    // ---------- PDFs ----------

    public function test_guest_invoice_pdf_and_signed_public_link(): void
    {
        $this->as('frontdesk@example.com');
        $inv = \App\Services\InvoiceService::issue($this->checkedIn());
        $this->as('frontdesk@example.com');
        $r = $this->get(route('admin.invoice.pdf', $inv));
        $r->assertOk();
        $this->assertStringStartsWith('%PDF-', $r->getContent());
        auth()->logout();
        $this->flushSession();
        $this->get(route('invoice.public.pdf', $inv))->assertForbidden(); // not signed
        $signed = URL::signedRoute('invoice.public.pdf', $inv);
        $this->get($signed)->assertOk();
    }

    public function test_purchase_order_pdf(): void
    {
        $this->as('store@example.com');
        $po = PurchaseOrder::firstOrFail();
        $r = $this->get(route('admin.purchase.pdf', $po));
        $r->assertOk();
        $this->assertStringStartsWith('%PDF-', $r->getContent());
        $this->as('waiter@example.com')->get(route('admin.purchase.pdf', $po))->assertForbidden();
    }

    // ---------- more than one hotel ----------

    public function test_a_second_hotel_has_its_own_halls_spa_and_supplier_books(): void
    {
        $this->as('owner@example.com');
        $this->post(route('admin.chain.store'), ['name' => 'Hill View Darjeeling', 'city' => 'Darjeeling', 'manager_name' => 'Hill Manager', 'manager_email' => 'hill@example.com', 'sample_rooms' => '1'])->assertRedirect();
        $h = \App\Models\Hotel::where('slug', 'hill-view-darjeeling')->firstOrFail();
        $this->assertSame(1, \App\Models\Department::withoutGlobalScopes()->where('hotel_id', $h->id)->where('profile', 'spa')->count());
        $this->post(route('admin.switch'), ['hotel_id' => $h->id])->assertRedirect();
        $this->get(route('admin.banquet.index'))->assertOk()->assertDontSee('Chatterjee');
        $this->get(route('admin.payables.index'))->assertOk()->assertDontSee('Kolkata Hotel Supplies');
        $this->get(route('admin.spa.index'))->assertOk();
        $this->assertSame(0, BanquetHall::count());
    }
}
