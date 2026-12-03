<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\HotelSubscription;
use App\Models\Invoice;
use App\Models\MessageTemplate;
use App\Models\OnboardingTask;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\HotelProvisioner;
use App\Services\InvoiceService;
use App\Services\Onboarding;
use App\Services\Subscriptions;
use App\Services\TallyExport;
use App\Support\Access;
use App\Support\Tenant;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase9Test extends TestCase
{
    use RefreshDatabase;

    private Hotel $two;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        \App\Support\AppSettings::set('sell_plans', '1'); // these tests cover the optional subscription features
        // hotel 1 (demo, Premium trial) and hotel 2 (Siliguri, Starter plan)
        $this->two = Hotel::where('slug', 'saptana-residency-siliguri')->firstOrFail();
        Tenant::set(1);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function as(string $email)
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    private function inHotel(int $id, callable $fn)
    {
        return Tenant::as($id, $fn);
    }

    // ---------- chain dashboard and hotel setup ----------

    public function test_only_the_owner_sees_the_chain_pages(): void
    {
        $this->as('owner@example.com')->get('/admin/chain')->assertOk()->assertSee('Grand Saptana')->assertSee('Saptana Residency Siliguri')->assertSee('Occupancy today');
        $this->get('/admin/chain/hotels/'.$this->two->id)->assertOk()->assertSee('Subscription')->assertSee('Go-live checklist');
        foreach (['manager@example.com', 'frontdesk@example.com', 'accounts@example.com', 'manager@siliguri.example'] as $e) {
            $this->as($e)->get('/admin/chain')->assertForbidden();
        }
        $this->as('manager@example.com')->post('/admin/chain/hotels', ['name' => 'X'])->assertForbidden();
        $this->as('manager@example.com')->get('/admin/r/subscription-plans')->assertForbidden();
        $this->as('owner@example.com')->get('/admin/r/subscription-plans')->assertOk()->assertSee('Premium');
    }

    public function test_a_new_hotel_is_set_up_with_everything_it_needs(): void
    {
        $this->as('owner@example.com');
        $plan = SubscriptionPlan::where('code', 'STD')->first();
        $before = Room::withoutGlobalScopes()->where('hotel_id', 1)->count();
        $resp = $this->post('/admin/chain/hotels', ['name' => 'Lake View Inn', 'city' => 'Digha', 'state' => 'West Bengal', 'phone' => '9830012345', 'email' => 'inn@example.com',
            'manager_name' => 'Lata', 'manager_email' => 'lata@lakeview.example', 'plan_id' => $plan->id, 'sample_rooms' => '1', 'domain' => 'lakeview.test']);
        $h = Hotel::where('slug', 'lake-view-inn')->firstOrFail();
        $resp->assertRedirect(route('admin.chain.hotel', $h));
        preg_match('#lata@lakeview.example / (\S+) #', session('ok'), $m);
        $this->assertGreaterThanOrEqual(10, strlen($m[1] ?? ''));

        $this->inHotel($h->id, function () use ($h, $plan) {
            $this->assertSame(10, Room::count());
            $this->assertGreaterThan(0, MessageTemplate::count());
            $this->assertGreaterThan(0, \App\Models\MenuItem::count());
            $this->assertGreaterThan(0, \App\Models\ChecklistTemplate::count());
            $this->assertSame(count(Onboarding::TASKS), OnboardingTask::count());
            $s = Subscriptions::current($h->id);
            $this->assertSame([$plan->id, 'trial'], [$s->subscription_plan_id, $s->status]);
        });
        $this->assertSame($before, Room::withoutGlobalScopes()->where('hotel_id', 1)->count()); // nothing leaked into hotel 1

        $u = User::where('email', 'lata@lakeview.example')->first();
        $this->assertSame(['manager', $h->id], [$u->role, $u->hotel_id]);
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => 'lata@lakeview.example', 'password' => $m[1]])->assertRedirect();
        $this->assertAuthenticatedAs($u);

        // same name again gets its own slug; duplicate login email or domain is refused
        $this->as('owner@example.com');
        $this->post('/admin/chain/hotels', ['name' => 'Lake View Inn', 'manager_name' => 'B', 'manager_email' => 'b@lakeview.example'])->assertRedirect();
        $this->assertTrue(Hotel::where('slug', 'lake-view-inn-2')->exists());
        $this->post('/admin/chain/hotels', ['name' => 'Dup', 'manager_name' => 'B', 'manager_email' => 'lata@lakeview.example'])->assertSessionHasErrors('manager_email');
        $this->post('/admin/chain/hotels', ['name' => 'Dup2', 'manager_name' => 'B', 'manager_email' => 'dup2@x.example', 'domain' => 'lakeview.test'])->assertSessionHasErrors('domain');
    }

    public function test_hotels_can_be_switched_off_and_a_domain_picks_its_hotel(): void
    {
        $this->two->update(['domain' => 'residency.test']);
        $this->get('http://residency.test/')->assertOk()->assertSee('Saptana Residency Siliguri');
        $this->get('http://other.test/')->assertOk()->assertSee('Grand Saptana'); // unknown domain: the default hotel

        $this->as('owner@example.com')->post('/admin/chain/hotels/'.$this->two->id.'/toggle')->assertSessionHas('ok');
        $this->assertFalse($this->two->fresh()->active);
        auth()->logout();
        $this->flushSession(); // the toggle's flash message would otherwise show on the next page
        $this->get('http://residency.test/')->assertOk()->assertDontSee('Saptana Residency Siliguri');

        $this->as('owner@example.com')->post('/admin/chain/hotels/1/toggle')->assertSessionHas('err'); // the only active hotel
        $this->post('/admin/chain/hotels/'.$this->two->id.'/toggle')->assertSessionHas('ok');
        $this->assertTrue($this->two->fresh()->active);
    }

    // ---------- isolation between hotels ----------

    public function test_every_hotel_owned_model_is_filtered_by_hotel(): void
    {
        $empty = Hotel::create(['name' => 'Empty Hotel', 'slug' => 'empty-hotel']);
        $checked = 0;
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (! is_subclass_of($class, Model::class) || ! in_array(\App\Models\Concerns\BelongsToHotel::class, class_uses_recursive($class), true)) {
                continue;
            }
            $total = $class::withoutGlobalScopes()->count();
            $this->assertSame(0, Tenant::as($empty->id, fn () => $class::query()->count()), "$class leaks into a hotel that owns nothing");
            $this->assertSame($class::withoutGlobalScopes()->where('hotel_id', 1)->count(), Tenant::as(1, fn () => $class::query()->count()), "$class count for hotel 1");
            $this->assertSame($class::withoutGlobalScopes()->where('hotel_id', $this->two->id)->count(), Tenant::as($this->two->id, fn () => $class::query()->count()), "$class count for hotel 2");
            $this->assertLessThanOrEqual($total, Tenant::as(1, fn () => $class::query()->count()));
            $checked++;
        }
        $this->assertGreaterThan(30, $checked);
    }

    public function test_a_hotel_cannot_open_or_list_another_hotels_records(): void
    {
        $res1 = Reservation::withoutGlobalScopes()->where('hotel_id', 1)->first();
        $guest1 = \App\Models\Guest::withoutGlobalScopes()->where('hotel_id', 1)->first();
        $this->as('manager@siliguri.example');
        $this->get('/admin/reservations/'.$res1->id)->assertNotFound();
        $this->get('/admin/reservations/'.$res1->id.'/folio')->assertNotFound();
        $this->get('/admin/reservations')->assertOk()->assertDontSee($res1->reference)->assertSee('Suman Ghosh');
        $this->get('/admin/guests')->assertOk()->assertDontSee($guest1->name);
        $this->get('/admin/r/rooms')->assertOk()->assertDontSee('>401<', false);
        $this->put('/admin/reservations/'.$res1->id, ['notes' => 'hack'])->assertNotFound();
        $this->post('/admin/reservations/'.$res1->id.'/cancel')->assertNotFound();
        $this->get('/admin/r/room-types/1/edit')->assertNotFound(); // hotel 1's room type id
        $this->assertNotSame('hack', $res1->fresh()->notes);

        // and the other way round
        $res2 = Reservation::withoutGlobalScopes()->where('hotel_id', $this->two->id)->first();
        $this->as('manager@example.com')->get('/admin/reservations/'.$res2->id)->assertNotFound();
    }

    public function test_switching_hotels_is_for_people_who_may_open_both(): void
    {
        $this->as('manager@example.com')->post('/admin/switch-hotel', ['hotel_id' => $this->two->id])->assertForbidden();
        $this->as('manager@siliguri.example')->post('/admin/switch-hotel', ['hotel_id' => 1])->assertForbidden();

        $this->as('owner@example.com')->post('/admin/switch-hotel', ['hotel_id' => $this->two->id])->assertRedirect();
        $this->get('/admin/reservations')->assertOk()->assertSee('Suman Ghosh')->assertDontSee('Arjun Mehta');
        $this->post('/admin/switch-hotel', ['hotel_id' => 1])->assertRedirect();
        $this->get('/admin/reservations')->assertOk()->assertSee('Arjun Mehta')->assertDontSee('Suman Ghosh');

        // a chain manager given both hotels may switch between them
        $m = User::where('email', 'manager@example.com')->first();
        $m->hotels()->attach($this->two->id);
        $this->actingAs($m->fresh())->post('/admin/switch-hotel', ['hotel_id' => $this->two->id])->assertRedirect();
    }

    // ---------- plans and limits ----------

    public function test_a_plan_switches_modules_off_for_that_hotel_only(): void
    {
        $id = $this->two->id;
        $this->assertFalse(Subscriptions::moduleEnabled($id, 'pos'));
        $this->assertTrue(Subscriptions::moduleEnabled($id, 'housekeeping'));
        $this->assertTrue(Subscriptions::moduleEnabled($id, 'billing')); // core is always on
        $this->assertTrue(Subscriptions::moduleEnabled(1, 'pos')); // Premium: everything

        $this->as('manager@siliguri.example');
        $this->get('/admin/housekeeping')->assertOk();
        foreach (['/admin/pos', '/admin/room-charges', '/admin/payroll', '/admin/hr', '/admin/channels', '/admin/night-audit', '/admin/reports', '/admin/tally'] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->get('/admin/r/menu-items')->assertForbidden(); // generic screens follow the plan too
        $this->get('/admin/reservations')->assertOk()->assertDontSee('Restaurant orders');
        Tenant::set($id);
        $this->assertFalse(Access::allows(User::where('email', 'manager@siliguri.example')->first(), 'pos'));

        // the same pages work in hotel 1
        $this->as('manager@example.com')->get('/admin/pos')->assertOk();
        $this->get('/admin/channels')->assertOk();

        // the owner is held to the hotel's plan too
        $this->as('owner@example.com')->post('/admin/switch-hotel', ['hotel_id' => $id]);
        $this->get('/admin/pos')->assertForbidden();

        // add an extra module and it opens
        $this->post('/admin/chain/hotels/'.$id.'/subscription', ['subscription_plan_id' => Subscriptions::current($id)->subscription_plan_id, 'status' => 'trial', 'starts_on' => today()->toDateString(),
            'contract_months' => 9, 'advance_months' => 3, 'extra_modules' => ['pos']])->assertSessionHas('ok');
        $this->post('/admin/switch-hotel', ['hotel_id' => $id]);
        $this->get('/admin/pos')->assertOk();
        $this->get('/admin/payroll')->assertForbidden();
    }

    public function test_paused_subscriptions_keep_only_the_core_screens_and_no_subscription_means_no_limits(): void
    {
        $s = Subscriptions::current($this->two->id);
        $s->update(['status' => 'paused']);
        $this->as('manager@siliguri.example');
        $this->get('/admin/housekeeping')->assertForbidden();
        $this->get('/admin/reservations')->assertOk()->assertSee('paused');
        $this->get('/admin/billing')->assertOk();

        $s->update(['status' => 'active']);
        $this->get('/admin/housekeeping')->assertOk();
        HotelSubscription::where('hotel_id', $this->two->id)->delete();
        $this->get('/admin/pos')->assertOk();
        $this->assertNull(Subscriptions::notice());

        // a plan with no module list includes everything
        $plan = SubscriptionPlan::create(['name' => 'All', 'code' => 'ALL', 'monthly_price' => 1, 'modules' => [], 'active' => true]);
        HotelSubscription::create(['hotel_id' => $this->two->id, 'subscription_plan_id' => $plan->id, 'starts_on' => today()->toDateString(), 'status' => 'active']);
        $this->get('/admin/pos')->assertOk();
    }

    public function test_the_room_limit_of_a_plan_is_enforced(): void
    {
        $id = $this->two->id;
        $this->inHotel($id, function () {
            $this->assertSame(10, Room::count());
            $t = \App\Models\RoomType::first();
            foreach (range(1, 5) as $n) {
                Room::create(['room_type_id' => $t->id, 'number' => '90'.$n, 'floor' => '9', 'status' => 'clean']);
            }
            $this->assertNotNull(Subscriptions::roomLimitMessage());
        });
        $t = $this->inHotel($id, fn () => \App\Models\RoomType::first());
        $this->as('manager@siliguri.example')->post('/admin/r/rooms', ['number' => '999', 'room_type_id' => (string) $t->id, 'floor' => '9', 'status' => 'clean'])->assertSessionHas('err');
        $this->assertSame(0, Room::withoutGlobalScopes()->where('hotel_id', $id)->where('number', '999')->count());
        // hotel 1 has no limit
        $t1 = \App\Models\RoomType::first();
        $this->as('manager@example.com')->post('/admin/r/rooms', ['number' => '999', 'room_type_id' => (string) $t1->id, 'floor' => '9', 'status' => 'clean'])->assertRedirect();
    }

    // ---------- subscription invoices ----------

    public function test_subscription_invoices_follow_the_plan_and_renew_on_payment(): void
    {
        $this->as('owner@example.com');
        $id = $this->two->id;
        $s = Subscriptions::current($id); // Starter at 2999, 3 months in advance
        $s->update(['starts_on' => '2026-12-01', 'status' => 'trial']);

        $this->post("/admin/chain/hotels/$id/invoice")->assertSessionHas('ok');
        $i1 = SubscriptionInvoice::where('hotel_id', $id)->firstOrFail();
        $this->assertEquals(8997.00, (float) $i1->amount); // 3 x 2999
        $this->assertEquals(1619.46, (float) $i1->gst); // 18%
        $this->assertSame(['2026-12-01', '2027-02-28', 'due'], [$i1->period_from->toDateString(), $i1->period_to->toDateString(), $i1->status]);
        $this->assertMatchesRegularExpression('/^SUB-\d{4}-0001$/', $i1->number);

        $this->post("/admin/chain/hotels/$id/invoice", ['months' => 1]);
        $i2 = SubscriptionInvoice::where('hotel_id', $id)->orderByDesc('id')->first();
        $this->assertSame('2027-03-01', $i2->period_from->toDateString()); // continues where the last one ended
        $this->assertSame('2027-03-31', $i2->period_to->toDateString());
        $this->assertNotSame($i1->number, $i2->number);

        $s->update(['custom_price' => 2000]);
        $this->post("/admin/chain/hotels/$id/invoice", ['months' => 2]);
        $this->assertEquals(4000.00, (float) SubscriptionInvoice::where('hotel_id', $id)->orderByDesc('id')->first()->amount);

        $this->post("/admin/chain/invoices/{$i1->id}/pay", ['payment_ref' => 'UTR123'])->assertSessionHas('ok');
        $this->assertSame(['paid', 'UTR123'], [$i1->fresh()->status, $i1->fresh()->payment_ref]);
        $this->assertSame(['2027-03-01', 'active'], [Subscriptions::current($id)->renews_on->toDateString(), Subscriptions::current($id)->status]);
        $this->post("/admin/chain/invoices/{$i1->id}/pay")->assertSessionHas('err');

        $this->get("/admin/chain/invoices/{$i1->id}")->assertOk()->assertSee($i1->number)->assertSee('10,616.46'); // 8997 + 1619.46
        $csv = $this->get('/admin/chain/invoices.csv')->assertOk();
        $this->assertStringContainsString($i1->number, $csv->streamedContent());
        $this->as('manager@example.com')->get("/admin/chain/invoices/{$i1->id}")->assertForbidden();

        // no subscription saved yet for a fresh hotel
        $this->as('owner@example.com')->post('/admin/chain/hotels', ['name' => 'Fresh', 'manager_name' => 'F', 'manager_email' => 'f@fresh.example']);
        $fresh = Hotel::where('slug', 'fresh')->first();
        $this->post("/admin/chain/hotels/{$fresh->id}/invoice")->assertSessionHas('err');
    }

    public function test_overdue_and_ended_subscriptions_show_a_notice_to_the_manager(): void
    {
        $id = $this->two->id;
        $s = Subscriptions::current($id);
        $s->update(['starts_on' => today()->subDays(30)->toDateString(), 'status' => 'active']);
        $inv = $this->inHotel($id, fn () => Subscriptions::invoice($s, 1));
        $this->assertStringContainsString($inv->number, $this->inHotel($id, fn () => Subscriptions::notice()));
        $this->as('manager@siliguri.example')->get('/admin/reservations')->assertOk()->assertSee('overdue');
        $this->as('frontdesk@example.com')->get('/admin/reservations')->assertOk()->assertDontSee('overdue'); // other hotel, no notice

        Subscriptions::markPaid($inv);
        $this->assertNull($this->inHotel($id, fn () => Subscriptions::notice()));
        $s->update(['status' => 'ended']);
        $this->assertStringContainsString('ended', $this->inHotel($id, fn () => Subscriptions::notice()));
    }

    public function test_plans_are_managed_in_the_generic_screen(): void
    {
        $this->as('owner@example.com');
        $this->post('/admin/r/subscription-plans', ['name' => 'Lite', 'code' => 'lite', 'monthly_price' => '999', 'max_rooms' => '8', 'modules' => 'housekeeping, rates', 'active' => '1'])->assertRedirect();
        $p = SubscriptionPlan::where('code', 'LITE')->firstOrFail();
        $this->assertSame(['housekeeping', 'rates'], $p->modules);
        $this->post('/admin/r/subscription-plans', ['name' => 'Lite2', 'code' => 'lite', 'monthly_price' => '999'])->assertSessionHas('err'); // duplicate code
    }

    // ---------- Tally ----------

    private function invoiced(): Invoice
    {
        $res = Reservation::where('status', 'checked_in')->orderBy('id')->firstOrFail();

        return InvoiceService::issue($res);
    }

    public function test_tally_vouchers_balance_and_the_xml_is_well_formed(): void
    {
        $inv = $this->invoiced();
        $v = TallyExport::vouchers(today(), today());
        $sale = collect($v['vouchers'])->firstWhere('number', $inv->number);
        $this->assertNotNull($sale);
        $this->assertSame('Sales', $sale['type']);
        $this->assertEqualsWithDelta(0.0, array_sum(array_column($sale['entries'], 1)), 0.001, 'debits and credits must cancel');
        $this->assertEqualsWithDelta(-(float) $inv->grand_total, $sale['entries'][0][1], 0.001);
        $ledgers = array_column($sale['entries'], 0);
        $this->assertContains('Room Revenue', $ledgers);
        $this->assertContains('Output CGST', $ledgers);
        $this->assertContains('Output SGST', $ledgers);

        $xml = TallyExport::xml(today(), today());
        $doc = simplexml_load_string($xml);
        $this->assertNotFalse($doc);
        $this->assertSame('Import Data', (string) $doc->HEADER->TALLYREQUEST);
        $this->assertStringContainsString('<VOUCHERNUMBER>'.$inv->number.'</VOUCHERNUMBER>', $xml);
        $this->assertStringContainsString('<LEDGER NAME="Room Revenue"', $xml); // masters on by default
        $this->assertStringNotContainsString('<LEDGER ', TallyExport::xml(today(), today(), true, true, false));
        $this->assertStringNotContainsString('<VOUCHER ', TallyExport::xml(today(), today(), false, false));
        $this->assertStringNotContainsString($inv->number, TallyExport::xml(today()->addDay(), today()->addDay())); // outside the dates

        $inv->update(['status' => 'void']);
        $this->assertNull(collect(TallyExport::vouchers(today(), today())['vouchers'])->firstWhere('number', $inv->number));
    }

    public function test_tally_maps_each_kind_of_line_to_its_own_ledger_and_balances_rounding(): void
    {
        $res = Reservation::where('status', 'checked_in')->orderBy('id')->firstOrFail();
        $lines = [
            ['desc' => 'Room', 'sac' => '9963', 'qty' => 1, 'unit' => 2800, 'taxable' => 2800.00, 'gst_rate' => 12, 'tax' => 336.00],
            ['desc' => 'Dinner', 'sac' => '996331', 'qty' => 1, 'unit' => 999.99, 'taxable' => 999.99, 'gst_rate' => 5, 'tax' => 50.00],
            ['desc' => 'Laundry', 'sac' => '999712', 'qty' => 1, 'unit' => 333.33, 'taxable' => 333.33, 'gst_rate' => 18, 'tax' => 60.00],
        ];
        $inv = InvoiceService::issue($res, $lines, 2, ['name' => 'Acme Ltd', 'gstin' => '19AAACA1234A1Z5']);
        $sale = collect(TallyExport::vouchers(today(), today())['vouchers'])->firstWhere('number', $inv->number);
        $by = collect($sale['entries'])->pluck(1, 0);
        $this->assertEquals(2800.00, $by['Room Revenue']);
        $this->assertEquals(999.99, $by['Restaurant Sales']);
        $this->assertEquals(333.33, $by['Other Hotel Income']);
        $this->assertSame('Acme Ltd', $sale['party']);
        $this->assertEqualsWithDelta(0.0, array_sum(array_column($sale['entries'], 1)), 0.001);

        TallyExport::saveSettings(['company' => 'Grand Saptana FY26', 'sales_room' => 'Accommodation Income', 'cgst' => 'CGST Payable']);
        $sale = collect(TallyExport::vouchers(today(), today())['vouchers'])->firstWhere('number', $inv->number);
        $this->assertContains('Accommodation Income', array_column($sale['entries'], 0));
        $this->assertContains('CGST Payable', array_column($sale['entries'], 0));
        $this->assertStringContainsString('<SVCURRENTCOMPANY>Grand Saptana FY26</SVCURRENTCOMPANY>', TallyExport::xml(today(), today()));
    }

    public function test_tally_receipts_refunds_and_credit_bills(): void
    {
        $res = Reservation::where('status', 'checked_in')->orderBy('id')->firstOrFail();
        $base = ['reservation_id' => $res->id, 'status' => 'paid', 'paid_at' => now()];
        $cash = Payment::create($base + ['type' => 'payment', 'method' => 'cash', 'amount' => 1500]);
        $upi = Payment::create($base + ['type' => 'payment', 'method' => 'upi', 'amount' => 2500]);
        $ref = Payment::create($base + ['type' => 'refund', 'method' => 'cash', 'amount' => 300]);
        $cred = Payment::create($base + ['type' => 'credit', 'method' => 'credit', 'amount' => 900]);
        Payment::create(['reservation_id' => $res->id, 'status' => 'created', 'type' => 'payment', 'method' => 'razorpay', 'amount' => 777, 'paid_at' => now()]); // never paid

        $v = collect(TallyExport::vouchers(today(), today())['vouchers']);
        $r1 = $v->firstWhere('number', 'RCPT-'.$cash->id);
        $this->assertSame(['Receipt', 'Cash'], [$r1['type'], $r1['entries'][0][0]]);
        $this->assertEquals(-1500.0, $r1['entries'][0][1]);
        $this->assertEquals('Bank Account (Receipts)', $v->firstWhere('number', 'RCPT-'.$upi->id)['entries'][0][0]);
        $p = $v->firstWhere('number', 'PAY-'.$ref->id);
        $this->assertSame('Payment', $p['type']);
        $this->assertEquals(-300.0, $p['entries'][0][1]); // party is debited when money goes back
        $this->assertNull($v->firstWhere('number', 'RCPT-'.$cred->id)); // charged to a company: no money moved
        $mine = ['RCPT-'.$cash->id, 'RCPT-'.$upi->id, 'PAY-'.$ref->id];
        $this->assertSame(3, $v->whereIn('number', $mine)->count());
        $this->assertNull($v->firstWhere('number', 'RCPT-'.($cred->id + 1))); // the unpaid online payment
        foreach ($v as $x) {
            $this->assertEqualsWithDelta(0.0, array_sum(array_column($x['entries'], 1)), 0.001);
        }
    }

    public function test_tally_screen_and_downloads(): void
    {
        $inv = $this->invoiced();
        $this->as('accounts@example.com')->get('/admin/tally')->assertOk()->assertSee('Not yet tried on a live Tally')->assertSee('Sales vouchers');
        $q = ['from' => today()->toDateString(), 'to' => today()->toDateString()];
        $x = $this->get('/admin/tally/download?'.http_build_query($q + ['format' => 'xml', 'sales' => 1, 'masters' => 1]))->assertOk();
        $this->assertStringContainsString('application/xml', $x->headers->get('content-type'));
        $this->assertStringContainsString('attachment', $x->headers->get('content-disposition'));
        $this->assertStringContainsString($inv->number, $x->getContent());
        $csv = $this->get('/admin/tally/download?'.http_build_query($q + ['format' => 'csv']))->assertOk();
        $this->assertStringContainsString('Voucher type', $csv->streamedContent());
        $this->assertStringContainsString($inv->number, $csv->streamedContent());
        $this->get('/admin/tally/download?from=2026-12-05&to=2026-12-01&format=xml')->assertSessionHasErrors('to');
        $this->post('/admin/tally/settings', ['company' => 'Books Ltd', 'cash' => 'Cash in Hand'])->assertSessionHas('ok');
        $this->get('/admin/tally')->assertSee('Books Ltd');
        $this->as('frontdesk@example.com')->get('/admin/tally')->assertForbidden();
        $this->as('manager@siliguri.example')->get('/admin/tally')->assertForbidden(); // reports are not in the Starter plan
    }

    // ---------- go-live checklist ----------

    public function test_the_checklist_ticks_what_it_can_see_and_never_unticks(): void
    {
        $this->inHotel($this->two->id, function () {
            $this->assertSame(count(Onboarding::TASKS), OnboardingTask::count());
            Onboarding::seed();
            Onboarding::seed();
            $this->assertSame(count(Onboarding::TASKS), OnboardingTask::count()); // seeding twice adds nothing
            $this->assertTrue(Onboarding::detect('rooms'));
        });
    }

    public function test_checklist_detection_and_manual_steps(): void
    {
        $made = HotelProvisioner::create(['name' => 'Bare Inn', 'manager_name' => 'B', 'manager_email' => 'b@bare.example']);
        Tenant::as($made['hotel']->id, function () {
            $this->assertFalse(Onboarding::detect('rooms'));
            $this->assertFalse(Onboarding::detect('profile')); // no address, phone, email or GSTIN yet
            $this->assertFalse(Onboarding::detect('staff')); // only the manager
            $this->assertTrue(Onboarding::detect('policy')); // a default policy is written
            $this->assertNull(Onboarding::detect('training')); // only a person can say
            Onboarding::refresh();
            $this->assertTrue(OnboardingTask::where('key', 'policy')->value('done'));
            $this->assertFalse((bool) OnboardingTask::where('key', 'rooms')->value('done'));

            HotelProvisioner::sampleRooms();
            User::create(['name' => 'Desk', 'email' => 'desk@bare.example', 'password' => 'password', 'role' => 'front_desk', 'hotel_id' => Tenant::id()]);
            Tenant::hotel()->update(['address' => '1 Road', 'phone' => '9830000000', 'email' => 'a@bare.example', 'gstin' => '19ABCDE1234F1Z5']);
            $this->assertGreaterThanOrEqual(3, Onboarding::refresh());
            $p = Onboarding::progress();
            $this->assertSame(['rooms', 'staff', 'profile'], array_values(array_intersect(['rooms', 'staff', 'profile'], OnboardingTask::where('done', true)->pluck('key')->all())));
            $this->assertSame((int) round($p['done'] / $p['total'] * 100), $p['percent']);

            // the system never unticks: remove the rooms and the tick stays
            Room::query()->delete();
            Onboarding::refresh();
            $this->assertTrue((bool) OnboardingTask::where('key', 'rooms')->value('done'));
        });
    }

    public function test_checklist_screen_toggle_and_access(): void
    {
        $this->as('manager@example.com')->get('/admin/checklist')->assertOk()->assertSee('Go-live checklist')->assertSee('Demo data removed');
        $t = OnboardingTask::where('key', 'training')->firstOrFail();
        $this->post("/admin/checklist/{$t->id}/toggle")->assertRedirect();
        $this->assertTrue($t->fresh()->done);
        $this->post("/admin/checklist/{$t->id}/toggle");
        $this->assertFalse($t->fresh()->done);
        $this->post('/admin/checklist/refresh')->assertSessionHas('ok');
        $this->as('frontdesk@example.com')->get('/admin/checklist')->assertForbidden();

        // one hotel cannot tick another's step
        $other = $this->inHotel($this->two->id, fn () => OnboardingTask::where('key', 'training')->first());
        $this->as('manager@example.com')->post("/admin/checklist/{$other->id}/toggle")->assertNotFound();
        $this->assertFalse($other->fresh()->done);
    }

    public function test_the_nightly_and_sync_commands_run_for_every_hotel(): void
    {
        $this->artisan('hotel:nightly')->expectsOutputToContain('Saptana Residency Siliguri')->assertSuccessful();
        $this->artisan('hotel:sync-ical')->expectsOutputToContain('Saptana Residency Siliguri')->assertSuccessful();
    }

    public function test_plans_and_billing_are_off_by_default_and_every_feature_is_on(): void
    {
        \App\Support\AppSettings::set('sell_plans', '0');
        $this->assertNull(Subscriptions::current($this->two->id));
        $this->assertTrue(Subscriptions::moduleEnabled($this->two->id, 'pos')); // Siliguri is on the Starter plan, but limits are ignored
        $this->assertNull(Subscriptions::roomLimitMessage());
        $this->as('owner@example.com')->get('/admin/chain')->assertOk()->assertDontSee('Subscription due')->assertDontSee('Invoices (CSV)')->assertSee('I sell this system as a monthly subscription');
        $this->get('/admin/chain/hotels/'.$this->two->id)->assertOk()->assertDontSee('Extra modules on top of the plan')->assertSee('Go-live checklist');
        $this->get('/admin/r/subscription-plans')->assertNotFound();
        $this->get('/admin/chain/invoices.csv')->assertNotFound();
        $this->post('/admin/chain/selling', ['on' => 1])->assertRedirect();
        $this->get('/admin/r/subscription-plans')->assertOk();
        $this->get('/admin/chain')->assertSee('Subscription due');
    }
}
