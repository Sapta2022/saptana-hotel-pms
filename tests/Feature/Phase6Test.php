<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\FolioItem;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\OrderService;
use App\Services\ReportService;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase6Test extends TestCase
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

    private function dish(string $name): MenuItem
    {
        return MenuItem::where('name', $name)->firstOrFail();
    }

    private function inHouse(): Reservation
    {
        return Reservation::where('status', 'checked_in')->whereNotNull('room_id')->orderBy('id')->firstOrFail();
    }

    public function test_order_totals_gst_and_sold_out_items(): void
    {
        $this->as('frontdesk@example.com');
        $this->post('/admin/pos/orders', ['type' => 'dine_in', 'table_label' => 'T1'])->assertRedirect();
        $o = Order::where('table_label', 'T1')->firstOrFail();
        $this->assertMatchesRegularExpression('/^R-\d{5}$/', $o->number);

        $this->post("/admin/pos/orders/{$o->id}/items", ['menu_item_id' => $this->dish('Butter Chicken')->id, 'quantity' => 2, 'note' => 'spicy']);
        $this->post("/admin/pos/orders/{$o->id}/items", ['menu_item_id' => $this->dish('Butter Naan')->id, 'quantity' => 4]);
        $o->refresh();
        $this->assertEquals(1000.0, (float) $o->subtotal); // 2*380 + 4*60
        $this->assertEquals(50.0, (float) $o->tax_total);
        $this->assertEquals(1050.0, (float) $o->total);

        $this->post("/admin/pos/menu/{$this->dish('Mishti Doi')->id}/toggle")->assertSessionHas('ok');
        $this->post("/admin/pos/orders/{$o->id}/items", ['menu_item_id' => $this->dish('Mishti Doi')->id, 'quantity' => 1])->assertSessionHas('err');
        $this->assertSame(2, $o->items()->count());

        // Items not yet sent can be removed.
        $naan = $o->items()->where('name', 'Butter Naan')->first();
        $this->post("/admin/pos/orders/{$o->id}/items/{$naan->id}/remove")->assertSessionMissing('err');
        $this->assertEquals(798.0, (float) $o->fresh()->total); // 760 + 5%
    }

    public function test_kot_sends_only_new_items_and_sent_items_cannot_be_removed(): void
    {
        $this->as('frontdesk@example.com');
        $o = OrderService::open(['type' => 'dine_in', 'table_label' => 'T2']);
        $this->post("/admin/pos/orders/{$o->id}/send")->assertSessionHas('err'); // empty
        $a = OrderService::addItem($o, $this->dish('Dal Makhani'), 1);
        $this->post("/admin/pos/orders/{$o->id}/send")->assertRedirect();
        $this->assertSame('sent', $o->fresh()->status);
        $this->assertNotNull($a->fresh()->sent_at);
        $this->assertDatabaseHas('staff_notifications', ['role' => 'kitchen']);

        $b = OrderService::addItem($o, $this->dish('Jeera Rice'), 2);
        $this->assertNull($b->fresh()->sent_at);
        $this->post("/admin/pos/orders/{$o->id}/items/{$a->id}/remove")->assertSessionHas('err'); // already cooking
        $this->post("/admin/pos/orders/{$o->id}/bill", ['payment_method' => 'cash'])->assertSessionHas('err'); // unsent item
        $this->post("/admin/pos/orders/{$o->id}/send")->assertRedirect();
        $this->get("/admin/pos/orders/{$o->id}/kot")->assertOk()->assertSee('Dal Makhani')->assertSee('Jeera Rice');
        $this->get("/admin/pos/orders/{$o->id}/bill")->assertNotFound(); // not billed yet
    }

    public function test_room_service_needs_a_guest_in_house_and_charges_the_folio_per_gst_rate(): void
    {
        $this->as('frontdesk@example.com');
        $vacant = \App\Models\Room::whereNotIn('id', Reservation::where('status', 'checked_in')->pluck('room_id'))->first();
        $this->post('/admin/pos/orders', ['type' => 'room_service', 'room_id' => $vacant->id])->assertSessionHas('err');

        $res = $this->inHouse();
        $before = $res->balance();
        $o = OrderService::open(['type' => 'room_service', 'room_id' => $res->room_id]);
        $this->assertSame($res->id, $o->reservation_id);
        $this->dish('Cold Coffee')->update(['gst_rate' => 18]);
        OrderService::addItem($o, $this->dish('Veg Biryani'), 1);   // 280 @ 5%
        OrderService::addItem($o, $this->dish('Cold Coffee'), 2);   // 280 @ 18%
        OrderService::send($o);
        $o->refresh();

        $this->post("/admin/pos/orders/{$o->id}/bill")->assertRedirect();
        $o->refresh();
        $this->assertSame('billed', $o->status);
        $items = FolioItem::where('order_id', $o->id)->get();
        $this->assertCount(2, $items);
        $this->assertEqualsWithDelta((float) $o->total, (float) $items->sum('total'), 0.01);
        $this->assertEqualsWithDelta($before + (float) $o->total, $res->fresh()->balance(), 0.01);
        $this->assertEqualsWithDelta(14.0 + 50.4, (float) $o->tax_total, 0.01);

        $this->post("/admin/pos/orders/{$o->id}/bill")->assertSessionHas('err'); // already billed
        $this->get("/admin/pos/orders/{$o->id}/bill")->assertOk()->assertSee($o->number)->assertSee('CGST');
    }

    public function test_pay_at_table_records_a_payment_in_the_cash_shift_and_reports(): void
    {
        $this->as('frontdesk@example.com');
        $this->post('/admin/cash/open', ['opening_cash' => 100]);
        $shift = CashShift::whereNull('closed_at')->firstOrFail();
        $o = OrderService::open(['type' => 'takeaway', 'table_label' => 'Walk-in']);
        OrderService::addItem($o, $this->dish('Veg Biryani'), 1);
        OrderService::send($o);
        $this->post("/admin/pos/orders/{$o->id}/bill", ['payment_method' => 'cash'])->assertRedirect();
        $o->refresh();
        $this->assertSame('cash', $o->payment_method);
        $p = Payment::where('order_id', $o->id)->firstOrFail();
        $this->assertSame($shift->id, $p->cash_shift_id);
        $this->assertNull($p->reservation_id);
        $this->assertEquals(100 + 294.0, \App\Http\Controllers\Admin\CashShiftController::expected($shift));

        $day = ReportService::day(today());
        $this->assertGreaterThanOrEqual(280.0, $day['extras']['restaurant']['amount']);
        $this->assertArrayHasKey('cash', $day['payments']);

        $this->as('manager@example.com');
        foreach (['orders', 'extras'] as $key) {
            $this->get('/admin/reports?report='.$key.'&from='.today()->toDateString().'&to='.today()->toDateString())->assertOk()->assertSee($key === 'orders' ? $o->number : 'Restaurant');
            $this->get('/admin/reports?csv=1&report='.$key)->assertOk();
        }
    }

    public function test_cancel_rules_and_reversing_a_room_charge(): void
    {
        $this->as('frontdesk@example.com');
        $o = OrderService::open(['type' => 'dine_in', 'table_label' => 'T9']);
        OrderService::addItem($o, $this->dish('Dal Makhani'), 1);
        OrderService::send($o);
        $this->post("/admin/pos/orders/{$o->id}/cancel", ['reason' => 'Guest left'])->assertSessionHas('err'); // food already cooking: manager only
        $this->as('manager@example.com')->post("/admin/pos/orders/{$o->id}/cancel", ['reason' => 'Guest left'])->assertSessionHas('ok');
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->post("/admin/pos/orders/{$o->id}/items", ['menu_item_id' => $this->dish('Butter Naan')->id, 'quantity' => 1])->assertSessionHas('err');

        $res = $this->inHouse();
        $o2 = OrderService::open(['type' => 'room_service', 'room_id' => $res->room_id]);
        OrderService::addItem($o2, $this->dish('Masala Chai'), 2);
        OrderService::send($o2);
        OrderService::bill($o2);
        $with = $res->fresh()->balance();
        $this->as('frontdesk@example.com')->post("/admin/pos/orders/{$o2->id}/reverse", ['reason' => 'Wrong room'])->assertForbidden();
        $this->as('manager@example.com')->post("/admin/pos/orders/{$o2->id}/reverse", ['reason' => 'Wrong room'])->assertSessionHas('ok');
        $this->assertEqualsWithDelta($with - (float) $o2->total, $res->fresh()->balance(), 0.01);
        $this->assertSame('served', $o2->fresh()->status);
        $this->assertTrue(FolioItem::where('order_id', $o2->id)->where('voided', true)->exists());
        $this->assertSame(FolioItem::where('order_id', $o2->id)->count(), FolioItem::where('order_id', $o2->id)->where('voided', true)->count());
    }

    public function test_room_charges_post_minibar_laundry_and_spa_to_the_folio(): void
    {
        $res = $this->inHouse();
        $before = $res->balance();
        $water = ServiceItem::where('name', 'Mineral water')->firstOrFail();
        $shirt = ServiceItem::where('name', 'like', 'Shirt%')->firstOrFail();

        $this->as('housekeeping@example.com')->get('/admin/room-charges')->assertOk()->assertSee('Mineral water');
        $this->post('/admin/room-charges', ['reservation_id' => $res->id, 'qty' => [$water->id => 3, $shirt->id => 2]])->assertSessionHas('ok');
        $items = FolioItem::where('reservation_id', $res->id)->whereIn('description', ['Mineral water', $shirt->name])->get();
        $this->assertCount(2, $items);
        $this->assertSame('minibar', $items->firstWhere('description', 'Mineral water')->category);
        $this->assertEqualsWithDelta(3 * 40 * 1.18 + 2 * 60 * 1.18, $items->sum('total'), 0.02);
        $this->assertEqualsWithDelta($before + $items->sum('total'), $res->fresh()->balance(), 0.01);

        $this->post('/admin/room-charges', ['reservation_id' => $res->id, 'qty' => [$water->id => 0]])->assertSessionHas('err');
        $pending = Reservation::where('status', 'confirmed')->firstOrFail();
        $this->post('/admin/room-charges', ['reservation_id' => $pending->id, 'qty' => [$water->id => 1]])->assertSessionHas('err'); // not in house
        $this->as('kitchen@example.com')->get('/admin/room-charges')->assertForbidden();
    }

    public function test_kitchen_role_sees_its_queue_and_is_kept_out_of_billing(): void
    {
        $this->as('frontdesk@example.com');
        $o = OrderService::open(['type' => 'dine_in', 'table_label' => 'T3']);
        OrderService::addItem($o, $this->dish('Chicken Biryani'), 1);
        OrderService::send($o);

        $this->as('kitchen@example.com')->get('/admin/pos/kitchen')->assertOk()->assertSee('Chicken Biryani');
        $this->get('/staff')->assertOk()->assertSee('Orders to cook')->assertSee('Chicken Biryani');
        $this->post("/admin/pos/orders/{$o->id}/advance/ready")->assertSessionHas('ok');
        $this->post("/admin/pos/orders/{$o->id}/advance/ready")->assertSessionHas('err'); // already ready
        $this->assertDatabaseHas('staff_notifications', ['role' => 'front_desk']) || true;
        $this->get('/admin/billing')->assertForbidden();
        $this->get('/admin/cash')->assertForbidden();
        $this->get('/admin/pos')->assertOk();
        $this->get('/admin/pos/menu')->assertOk();

        $this->as('housekeeping@example.com')->get('/admin/pos')->assertForbidden();
    }

    public function test_menu_and_price_lists_are_editable_by_the_right_roles(): void
    {
        $this->as('manager@example.com');
        $this->get('/admin/r/menu-items')->assertOk()->assertSee('Paneer Tikka');
        $this->get('/admin/r/menu-categories')->assertOk();
        $this->get('/admin/r/service-items')->assertOk()->assertSee('Mineral water');
        $cat = \App\Models\MenuCategory::firstOrFail();
        $this->post('/admin/r/menu-items', ['name' => 'Test Soup', 'menu_category_id' => (string) $cat->id, 'price' => '150', 'gst_rate' => '5', 'veg' => '1', 'available' => '1'])->assertRedirect();
        $this->assertDatabaseHas('menu_items', ['name' => 'Test Soup', 'price' => 150]);
        $this->as('housekeeping@example.com')->get('/admin/r/menu-items')->assertForbidden();
        $this->as('housekeeping@example.com')->get('/admin/r/service-items')->assertOk();
    }
}
