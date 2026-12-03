<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Expense;
use App\Models\FolioItem;
use App\Models\Hotel;
use App\Models\LaundryOrder;
use App\Models\PurchaseOrder;
use App\Models\Reservation;
use App\Models\StockItem;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\LaundryService;
use App\Services\StockService;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase10Test extends TestCase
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

    // ---------- departments and their workspaces ----------

    public function test_every_hotel_gets_the_standard_departments_and_staff_are_placed_in_them(): void
    {
        foreach (Hotel::all() as $h) {
            $this->assertSame(12, Department::withoutGlobalScopes()->where('hotel_id', $h->id)->count(), $h->name);
        }
        $this->assertSame(0, User::where('hotel_id', 1)->where('role', '!=', 'owner')->where('role', '!=', 'staff')->whereNull('department_id')->count());
        $restaurant = Department::where('profile', 'waiter')->first();
        $this->assertSame(2, $restaurant->users()->count()); // more than one user per department
        $this->assertSame(3, Department::where('profile', 'housekeeping')->first()->users()->count());
    }

    public function test_each_department_lands_on_its_own_workspace(): void
    {
        foreach ([
            'frontdesk@example.com' => 'Arrivals today', 'housekeeping@example.com' => 'Housekeeping workspace', 'waiter@example.com' => 'Restaurant workspace',
            'kitchen@example.com' => 'Kitchen workspace', 'laundry@example.com' => 'Laundry workspace', 'maintenance@example.com' => 'Maintenance workspace',
            'accounts@example.com' => 'Accounts workspace', 'hr@example.com' => 'HR &amp; admin workspace', 'store@example.com' => 'Store &amp; purchase workspace',
        ] as $email => $text) {
            $u = User::where('email', $email)->firstOrFail();
            $resp = $this->as($email)->get('/admin');
            if ($u->role === 'front_desk') {
                $resp->assertOk()->assertSee($text);
            } else {
                $resp->assertRedirect(route('admin.portal', $u->role));
                $this->get(route('admin.portal', $u->role))->assertOk()->assertSee($text, false);
            }
        }
        $this->as('owner@example.com')->get('/admin')->assertOk()->assertSee('Departments at a glance')->assertSee('Laundry')->assertSee('Store &amp; Purchase', false);
    }

    public function test_a_department_cannot_open_another_departments_screens(): void
    {
        $deny = [
            'waiter@example.com' => ['admin.laundry.index', 'admin.stock.index', 'admin.purchase.index', 'admin.reservations.index', 'admin.hr.index', 'admin.billing.index'], // Wasim is a head, so he may open Departments (own team only)
            'waiter2@example.com' => ['admin.departments.index', 'admin.stock.index'],
            'kitchen@example.com' => ['admin.laundry.index', 'admin.stock.index', 'admin.expenses.index', 'admin.reservations.index'],
            'laundry@example.com' => ['admin.pos.index', 'admin.stock.index', 'admin.reservations.index', 'admin.housekeeping.index', 'admin.expenses.index', 'admin.hr.index'],
            'housekeeping@example.com' => ['admin.pos.index', 'admin.stock.index', 'admin.purchase.index', 'admin.hr.index', 'admin.reports.index'],
            'store@example.com' => ['admin.laundry.index', 'admin.pos.index', 'admin.reservations.index', 'admin.hr.index', 'admin.billing.index'],
            'hr@example.com' => ['admin.stock.index', 'admin.laundry.index', 'admin.pos.index', 'admin.reservations.index', 'admin.billing.index'],
            'accounts@example.com' => ['admin.laundry.index', 'admin.stock.index' => 200, 'admin.hr.index'],
            'maintenance@example.com' => ['admin.laundry.index', 'admin.pos.index', 'admin.stock.index', 'admin.housekeeping.index'],
        ];
        foreach ($deny as $email => $routes) {
            $this->as($email);
            foreach ($routes as $k => $v) {
                [$name, $want] = is_int($k) ? [$v, 403] : [$k, $v];
                $resp = $this->get(route($name));
                $this->assertSame($want, $resp->getStatusCode(), $email.' '.$name);
            }
        }
        // ...but each can open its own
        foreach ([
            'waiter@example.com' => ['admin.pos.index', 'admin.pos.kitchen', 'admin.requests.index'], 'kitchen@example.com' => ['admin.pos.kitchen', 'admin.requests.index'],
            'laundry@example.com' => ['admin.laundry.index', 'admin.laundry.create', 'admin.requests.index'], 'housekeeping@example.com' => ['admin.housekeeping.index', 'admin.laundry.index', 'admin.requests.index'],
            'store@example.com' => ['admin.stock.index', 'admin.purchase.index', 'admin.purchase.create', 'admin.requests.index'], 'hr@example.com' => ['admin.hr.index', 'admin.payroll.index', 'admin.departments.index'],
            'accounts@example.com' => ['admin.billing.index', 'admin.reports.index', 'admin.stock.index'], 'maintenance@example.com' => ['admin.maintenance.index'],
        ] as $email => $routes) {
            $this->as($email);
            foreach ($routes as $name) {
                $resp = $this->get(route($name));
                $this->assertSame(200, $resp->getStatusCode(), $email.' '.$name);
            }
        }
        // a department sees only its own workspace; the owner and manager can open any
        $this->as('waiter@example.com')->get(route('admin.portal', 'laundry'))->assertForbidden();
        foreach (['owner@example.com', 'manager@example.com'] as $e) {
            foreach (array_keys(array_diff_key(config('hotel.roles'), ['owner' => 1])) as $role) {
                $this->as($e)->get(route('admin.portal', $role))->assertOk();
            }
        }
    }

    public function test_the_owner_adds_a_department_and_several_users_who_can_all_sign_in(): void
    {
        $this->as('owner@example.com');
        $this->post(route('admin.departments.store'), ['name' => 'Spa', 'profile' => 'staff', 'description' => 'Spa team'])->assertRedirect();
        $spa = Department::where('name', 'Spa')->firstOrFail();
        $this->post(route('admin.departments.users.add', $spa), ['name' => 'Spa One', 'email' => 'spa1@example.com', 'password' => 'secret1234', 'designation' => 'Therapist'])->assertRedirect();
        $this->post(route('admin.departments.users.add', $spa), ['name' => 'Spa Two', 'email' => 'spa2@example.com', 'is_head' => '1'])->assertRedirect();
        $this->assertSame(2, $spa->users()->count());
        $this->assertSame(['staff', 1], [User::where('email', 'spa1@example.com')->value('role'), (int) User::where('email', 'spa1@example.com')->value('hotel_id')]);
        $this->assertTrue((bool) User::where('email', 'spa2@example.com')->value('is_head'));
        $this->post(route('admin.departments.store'), ['name' => 'Spa', 'profile' => 'staff'])->assertSessionHasErrors('name'); // duplicate
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => 'spa1@example.com', 'password' => 'secret1234'])->assertRedirect();
        $this->assertAuthenticated();
        $this->get(route('admin.portal', 'staff'))->assertOk()->assertSee('My workspace');
    }

    public function test_a_department_head_manages_only_their_own_team(): void
    {
        $restaurant = Department::where('profile', 'waiter')->first();
        $laundry = Department::where('profile', 'laundry')->first();
        // Wasim is head of Restaurant & Bar; Rita is not a head
        $this->as('waiter@example.com')->get(route('admin.departments.index'))->assertOk()->assertSee('Restaurant &amp; Bar', false)->assertDontSee('Laundry supervisor');
        $this->post(route('admin.departments.users.add', $restaurant), ['name' => 'New Waiter', 'email' => 'waiter3@example.com'])->assertRedirect();
        $this->assertSame('waiter', User::where('email', 'waiter3@example.com')->value('role'));
        $this->post(route('admin.departments.users.add', $laundry), ['name' => 'Sneaky', 'email' => 'sneaky@example.com'])->assertForbidden();
        $this->post(route('admin.departments.store'), ['name' => 'Mine', 'profile' => 'waiter'])->assertForbidden();
        $this->as('waiter2@example.com')->get(route('admin.departments.index'))->assertForbidden();
    }

    public function test_hr_cannot_hand_out_manager_access(): void
    {
        $mgmt = Department::where('profile', 'manager')->first();
        $this->as('hr@example.com')->post(route('admin.departments.users.add', $mgmt), ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
        $this->post(route('admin.departments.store'), ['name' => 'Bosses', 'profile' => 'manager'])->assertSessionHasErrors('profile');
        $this->as('manager@example.com')->post(route('admin.departments.users.add', $mgmt), ['name' => 'Second Manager', 'email' => 'm2@example.com'])->assertRedirect();
        $this->assertSame('manager', User::where('email', 'm2@example.com')->value('role'));
    }

    public function test_moving_a_user_changes_what_they_can_open(): void
    {
        $laundry = Department::where('profile', 'laundry')->first();
        $rita = User::where('email', 'waiter2@example.com')->first();
        $this->as('hr@example.com')->put(route('admin.departments.user.save', $rita->id), ['name' => 'Rita', 'email' => 'waiter2@example.com', 'department_id' => $laundry->id, 'active' => '1'])->assertRedirect();
        $this->assertSame('laundry', $rita->fresh()->role);
        $this->as('waiter2@example.com')->get(route('admin.laundry.index'))->assertOk();
        $this->get(route('admin.pos.index'))->assertForbidden();
        // switching a login off blocks it
        $this->as('hr@example.com')->put(route('admin.departments.user.save', $rita->id), ['name' => 'Rita', 'email' => 'waiter2@example.com', 'department_id' => $laundry->id])->assertRedirect();
        $this->assertFalse($rita->fresh()->active);
        $this->as('waiter2@example.com')->get(route('admin.laundry.index'))->assertForbidden();
    }

    // ---------- more than one hotel ----------

    public function test_the_owner_can_add_hotels_and_each_has_its_own_departments_and_data(): void
    {
        $owner = $this->as('owner@example.com');
        $owner->get('/admin')->assertOk()->assertSee('Add another hotel')->assertSee('name="hotel_id"', false);
        $owner->get(route('admin.chain.index'))->assertOk()->assertSee('Add a hotel')->assertSee('Grand Saptana')->assertSee('Occupancy today');
        $resp = $this->post(route('admin.chain.store'), ['name' => 'Sea Breeze Digha', 'city' => 'Digha', 'manager_name' => 'Sea Manager', 'manager_email' => 'sea@example.com', 'sample_rooms' => '1']);
        $h = Hotel::where('slug', 'sea-breeze-digha')->firstOrFail();
        $resp->assertRedirect();
        $this->assertSame(12, Department::withoutGlobalScopes()->where('hotel_id', $h->id)->count());
        $mgr = User::where('email', 'sea@example.com')->first();
        $this->assertSame('Management', Department::withoutGlobalScopes()->find($mgr->department_id)->name);
        // the owner switches to it; the stock and laundry of hotel 1 are not visible there
        $this->post(route('admin.switch'), ['hotel_id' => $h->id])->assertRedirect();
        $this->get(route('admin.stock.index'))->assertOk()->assertDontSee('Basmati rice');
        $this->get(route('admin.departments.index'))->assertOk()->assertSee('Sea Breeze Digha');
        $this->post(route('admin.switch'), ['hotel_id' => 1])->assertRedirect();
        $this->get(route('admin.stock.index'))->assertSee('Basmati rice');
        // that hotel's own manager cannot see hotel 1
        $this->as('sea@example.com')->get(route('admin.stock.index'))->assertOk()->assertDontSee('Basmati rice');
    }

    public function test_one_hotel_works_without_any_chain_clutter(): void
    {
        Hotel::where('id', '!=', 1)->delete();
        $this->as('owner@example.com')->get('/admin')->assertOk()->assertDontSee('name="hotel_id"', false)->assertDontSee('Add another hotel');
        $this->get(route('admin.chain.index'))->assertOk()->assertSee('one hotel')->assertSee('I run more than one hotel')->assertDontSee('Add a hotel')->assertDontSee('name="manager_email"', false);
        // adding a hotel is refused until the owner turns the setting on
        $this->post(route('admin.chain.store'), ['name' => 'Too Early', 'manager_name' => 'X', 'manager_email' => 'early@example.com'])->assertSessionHas('err');
        $this->assertSame(0, Hotel::where('name', 'Too Early')->count());
        $this->post(route('admin.chain.multi'), ['on' => 1])->assertSessionHas('ok');
        $this->get('/admin')->assertOk()->assertSee('Add another hotel');
        $this->get(route('admin.chain.index'))->assertOk()->assertSee('Add a hotel')->assertSee('Multiple hotels is on');
        $this->post(route('admin.chain.multi'), ['on' => 0])->assertSessionHas('ok'); // can go back while there is one hotel
        $this->get('/admin')->assertOk()->assertDontSee('Add another hotel');
    }

    public function test_a_group_user_can_be_given_access_to_several_hotels(): void
    {
        $two = Hotel::where('id', '!=', 1)->first();
        $acc = User::where('email', 'accounts@example.com')->first();
        $this->as('owner@example.com')->put(route('admin.departments.user.save', $acc->id), [
            'name' => $acc->name, 'email' => $acc->email, 'department_id' => $acc->department_id, 'active' => '1', 'hotel_ids' => [$two->id],
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing([1, $two->id], $acc->fresh()->accessibleHotelIds());
        $this->as('accounts@example.com')->get('/admin/portal/accountant')->assertOk()->assertSee($two->name);
        $this->post(route('admin.switch'), ['hotel_id' => $two->id])->assertRedirect();
        $this->as('frontdesk@example.com')->post(route('admin.switch'), ['hotel_id' => $two->id])->assertForbidden();
    }

    // ---------- laundry ----------

    private function inHouse(): Reservation
    {
        return Reservation::where('status', 'checked_in')->whereNotNull('room_id')->firstOrFail();
    }

    public function test_laundry_for_an_in_house_guest_is_charged_to_the_room(): void
    {
        $res = $this->inHouse();
        $price = \App\Models\ServiceItem::where('category', 'laundry')->where('name', 'Shirt / T-shirt wash & iron')->first();
        $this->as('laundry@example.com');
        $this->post(route('admin.laundry.store'), ['kind' => 'guest', 'room_id' => $res->room_id, 'service' => 'regular', 'qty' => [$price->id => 4]])->assertRedirect();
        $o = LaundryOrder::latest('id')->first();
        $this->assertEqualsWithDelta(4 * 60 * 1.18, (float) $o->total, 0.01);
        $this->post(route('admin.laundry.advance', [$o, 'washing']))->assertSessionHas('ok');
        $this->post(route('admin.laundry.advance', [$o, 'ready']))->assertSessionHas('ok');
        $this->post(route('admin.laundry.advance', [$o, 'delivered']))->assertSessionHas('err'); // not billed yet
        $this->post(route('admin.laundry.charge', $o))->assertSessionHas('ok');
        $f = FolioItem::where('reservation_id', $res->id)->where('category', 'laundry')->latest('id')->first();
        $this->assertEqualsWithDelta((float) $o->fresh()->total, (float) $f->total, 0.01);
        $this->post(route('admin.laundry.charge', $o))->assertSessionHas('err'); // cannot bill twice
        $this->post(route('admin.laundry.advance', [$o, 'delivered']))->assertSessionHas('ok');
        $this->assertSame('delivered', $o->fresh()->status);
    }

    public function test_express_costs_more_and_walk_in_customers_pay_at_the_counter(): void
    {
        $price = \App\Models\ServiceItem::where('category', 'laundry')->where('name', 'Suit dry clean')->first();
        $this->as('frontdesk@example.com');
        $o = LaundryService::create(['kind' => 'walk_in', 'customer_name' => 'Mr Das', 'service' => 'express'], [$price->id => 1]);
        $this->assertEqualsWithDelta(380 * 1.5 * 1.18, (float) $o->total, 0.01);
        $this->post(route('admin.laundry.charge', $o), ['payment_method' => 'cash'])->assertSessionHas('ok');
        $this->assertSame(1, \App\Models\Payment::where('laundry_order_id', $o->id)->count());
        $this->post(route('admin.laundry.cancel', $o))->assertSessionHas('err'); // already paid
        // an outside customer needs a name, and a guest order needs a checked-in room
        $this->post(route('admin.laundry.store'), ['kind' => 'walk_in', 'service' => 'regular', 'qty' => [$price->id => 1]])->assertSessionHas('err');
        $this->post(route('admin.laundry.store'), ['kind' => 'guest', 'service' => 'regular', 'qty' => [$price->id => 1]])->assertSessionHas('err');
    }

    public function test_hotel_linen_is_tracked_free_of_charge(): void
    {
        $this->as('laundry@example.com');
        $this->post(route('admin.laundry.store'), ['kind' => 'hotel', 'service' => 'regular', 'linen' => ['Bed sheet' => 12, 'Bath towel' => 8]])->assertRedirect();
        $o = LaundryOrder::latest('id')->first();
        $this->assertSame([0.0, 20], [(float) $o->total, (int) $o->items->sum('quantity')]);
        $this->post(route('admin.laundry.advance', [$o, 'washing']))->assertSessionHas('ok');
        $this->post(route('admin.laundry.advance', [$o, 'ready']))->assertSessionHas('ok');
        $this->post(route('admin.laundry.advance', [$o, 'delivered']))->assertSessionHas('ok'); // no billing step for own linen
        $this->get(route('admin.laundry.show', $o))->assertOk();
        $this->get(route('admin.laundry.slip', $o))->assertOk()->assertSee($o->number);
    }

    public function test_the_laundry_team_edits_its_own_price_list_only(): void
    {
        $this->as('laundry@example.com')->get(route('admin.resource.index', 'laundry-prices'))->assertOk()->assertSee('Suit dry clean')->assertDontSee('Soft drink');
        $this->post(route('admin.resource.store', 'laundry-prices'), ['name' => 'Blanket', 'price' => 200, 'gst_rate' => 18, 'active' => '1'])->assertRedirect();
        $this->assertSame('laundry', \App\Models\ServiceItem::where('name', 'Blanket')->value('category'));
        $this->get(route('admin.resource.index', 'suppliers'))->assertForbidden();
        $this->get(route('admin.resource.index', 'users'))->assertForbidden();
    }

    // ---------- store, purchase, requests, expenses ----------

    public function test_stock_cannot_go_below_zero_and_every_change_is_logged(): void
    {
        $this->as('store@example.com');
        $item = StockItem::where('name', 'Paneer')->first(); // 8 kg
        $this->post(route('admin.stock.move', $item), ['action' => 'out', 'qty' => 3, 'department_id' => Department::where('profile', 'kitchen')->value('id')])->assertSessionHas('ok');
        $this->assertSame('5.00', $item->fresh()->qty);
        $this->post(route('admin.stock.move', $item), ['action' => 'out', 'qty' => 9])->assertSessionHas('err');
        $this->assertSame('5.00', $item->fresh()->qty);
        $this->post(route('admin.stock.move', $item), ['action' => 'count', 'qty' => 4.5, 'note' => 'Monthly count'])->assertSessionHas('ok');
        $this->post(route('admin.stock.move', $item), ['action' => 'in', 'qty' => 10, 'unit_cost' => 350])->assertSessionHas('ok');
        $item->refresh();
        $this->assertSame(['14.50', '350.00'], [$item->qty, $item->last_cost]);
        $this->assertSame(4, $item->movements()->count()); // opening, out, count, in (the refused one leaves no line)
        $this->get(route('admin.stock.show', $item))->assertOk()->assertSee('Monthly count');
        $this->assertTrue(StockItem::where('name', 'Toilet roll')->first()->isLow()); // 60 on hand, minimum 80
        $this->get(route('admin.stock.index', ['low' => 1]))->assertOk()->assertSee('Toilet roll')->assertDontSee('Basmati rice');
    }

    public function test_a_purchase_order_adds_stock_only_once_when_received(): void
    {
        $this->as('store@example.com');
        $sup = \App\Models\Supplier::first();
        $roll = StockItem::where('name', 'Toilet roll')->first();
        $before = (float) $roll->qty;
        $this->post(route('admin.purchase.store'), ['supplier_id' => $sup->id, 'order_date' => today()->toDateString(), 'lines' => [['stock_item_id' => $roll->id, 'quantity' => 100, 'unit_cost' => 21, 'gst_rate' => 18], ['stock_item_id' => '', 'quantity' => '']]])->assertRedirect();
        $po = PurchaseOrder::latest('id')->first();
        $this->assertEqualsWithDelta(2100 * 1.18, (float) $po->total, 0.01);
        $this->assertSame($before, (float) $roll->fresh()->qty); // ordering does not add stock
        $this->post(route('admin.purchase.receive', $po))->assertSessionHas('ok');
        $this->assertSame($before + 100, (float) $roll->fresh()->qty);
        $this->assertSame('21.00', $roll->fresh()->last_cost);
        $this->post(route('admin.purchase.receive', $po))->assertSessionHas('err'); // not twice
        $this->assertSame($before + 100, (float) $roll->fresh()->qty);
        $this->post(route('admin.purchase.store'), ['supplier_id' => $sup->id, 'order_date' => today()->toDateString(), 'lines' => [['stock_item_id' => '', 'quantity' => '']]])->assertSessionHas('err');
        $this->get(route('admin.purchase.create', ['low' => 1]))->assertOk()->assertSee('Toilet roll');
    }

    public function test_departments_request_items_and_the_store_issues_them(): void
    {
        $item = StockItem::where('name', 'LED bulb 9W')->first(); // 30
        $this->as('maintenance@example.com')->post(route('admin.requests.store'), ['stock_item_id' => $item->id, 'quantity' => 6, 'note' => 'Corridor'])->assertSessionHas('ok');
        $req = StockRequest::latest('id')->first();
        $this->assertSame(Department::where('profile', 'maintenance')->value('id'), $req->department_id);
        $this->post(route('admin.requests.issue', $req))->assertForbidden(); // only the store issues
        $this->get(route('admin.requests.index'))->assertOk()->assertSee('Corridor');

        $this->as('store@example.com')->get(route('admin.requests.index'))->assertSee('Corridor')->assertSee('LED bulb');
        $this->post(route('admin.requests.issue', $req))->assertSessionHas('ok');
        $this->assertSame('24.00', $item->fresh()->qty);
        $this->assertSame(Department::where('profile', 'maintenance')->value('id'), $item->movements()->first()->department_id); // cost goes to the department
        $this->post(route('admin.requests.issue', $req))->assertSessionHas('err');
        // asking for more than the store has fails at issue time and leaves the request open
        $this->as('housekeeping@example.com')->post(route('admin.requests.store'), ['stock_item_id' => $item->id, 'quantity' => 500]);
        $big = StockRequest::latest('id')->first();
        $this->as('store@example.com')->post(route('admin.requests.issue', $big))->assertSessionHas('err');
        $this->assertSame('requested', $big->fresh()->status);
        $this->post(route('admin.requests.reject', $big))->assertSessionHas('ok');
        $this->assertSame('rejected', $big->fresh()->status);
    }

    public function test_expenses_are_for_accounts_and_managers(): void
    {
        $this->as('accounts@example.com')->post(route('admin.resource.store', 'expenses'), ['spent_on' => today()->toDateString(), 'category' => 'repairs', 'amount' => 1500, 'paid_to' => 'Mason', 'method' => 'cash'])->assertRedirect();
        $this->assertSame(1500.0, (float) Expense::latest('id')->first()->amount);
        $this->get(route('admin.expenses.index'))->assertRedirect(route('admin.resource.index', 'expenses'));
        $this->get(route('admin.resource.index', 'expenses'))->assertOk()->assertSee('Mason');
        $this->get(route('admin.portal', 'accountant'))->assertOk()->assertSee('Expenses this month');
        foreach (['hr@example.com', 'waiter@example.com', 'store@example.com'] as $e) {
            $this->as($e)->get(route('admin.resource.index', 'expenses'))->assertForbidden();
        }
    }

    public function test_store_data_stays_inside_its_hotel(): void
    {
        $two = Hotel::where('id', '!=', 1)->first();
        Tenant::as($two->id, fn () => StockItem::create(['name' => 'Siliguri Tea', 'category' => 'kitchen', 'unit' => 'kg']));
        $this->as('store@example.com')->get(route('admin.stock.index'))->assertOk()->assertDontSee('Siliguri Tea')->assertSee('Basmati rice');
        $this->assertSame(0, StockItem::where('name', 'Siliguri Tea')->count());
    }

    public function test_the_staff_sidebar_shows_only_the_departments_own_menu(): void
    {
        $this->as('laundry@example.com')->get(route('admin.portal', 'laundry'))->assertOk()->assertSee('Laundry')->assertSee('Stock requests')->assertDontSee('Night audit')->assertDontSee('Payroll')->assertDontSee('Add another hotel');
        $this->as('waiter@example.com')->get(route('admin.portal', 'waiter'))->assertOk()->assertSee('Kitchen screen')->assertDontSee('Purchase orders')->assertDontSee('Reservations');
        $this->as('owner@example.com')->get('/admin')->assertSee('Night audit')->assertSee('Purchase orders')->assertSee('Laundry')->assertSee('Departments &amp; logins', false);
    }
}
