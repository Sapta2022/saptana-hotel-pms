<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Expense;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\ServiceItem;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LaundryService;
use App\Services\StockService;
use App\Support\Departments;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/**
 * Departments with several users each, a laundry price list and orders, a stocked store, suppliers, a purchase order,
 * stock requests and expenses. Safe to run again on a live demo: every step checks before it adds.
 */
class Phase10Seeder extends Seeder
{
    public function run(): void
    {
        Tenant::eachHotel(fn (Hotel $h) => Departments::seed($h->id));

        $hotel = Hotel::query()->orderBy('id')->first();
        if (! $hotel) {
            return;
        }
        Tenant::as($hotel->id, function () use ($hotel) {
            $this->people($hotel);
            $this->laundry();
            $this->store();
            $this->expenses();
        });
    }

    private function people(Hotel $hotel): void
    {
        // [name, email, profile, title, head?]
        foreach ([
            ['Wasim Waiter', 'waiter@example.com', 'waiter', 'Captain', true], ['Rita Waiter', 'waiter2@example.com', 'waiter', 'Waiter', false],
            ['Lata Laundry', 'laundry@example.com', 'laundry', 'Laundry supervisor', true], ['Lal Laundry', 'laundry2@example.com', 'laundry', 'Presser', false],
            ['Sunil Store', 'store@example.com', 'store', 'Store keeper', true], ['Hira HR', 'hr@example.com', 'hr', 'HR executive', true],
            ['Hari Housekeeping', 'housekeeping2@example.com', 'housekeeping', 'Room attendant', false], ['Hasina Housekeeping', 'housekeeping3@example.com', 'housekeeping', 'Room attendant', false],
            ['Karan Kitchen', 'kitchen2@example.com', 'kitchen', 'Commis', false], ['Fiona Front Desk', 'frontdesk2@example.com', 'front_desk', 'Receptionist', false],
            ['Mohan Maintenance', 'maintenance2@example.com', 'maintenance', 'Electrician', false],
        ] as [$name, $email, $profile, $title, $head]) {
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }
            User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'role' => $profile, 'hotel_id' => $hotel->id, 'designation' => $title, 'is_head' => $head, 'joined_on' => today()->subMonths(6)]);
        }
        Departments::seed($hotel->id);
        // Heads for departments that already had one user.
        foreach (['housekeeping@example.com', 'kitchen@example.com', 'maintenance@example.com', 'accounts@example.com', 'frontdesk@example.com'] as $e) {
            User::query()->where('email', $e)->update(['is_head' => true]);
        }
    }

    private function laundry(): void
    {
        foreach ([['Shirt / T-shirt wash & iron', 60], ['Trousers wash & iron', 80], ['Saree / dress', 150], ['Bed sheet', 70], ['Bath towel', 40], ['Suit dry clean', 380], ['Jacket dry clean', 320], ['Ironing only (per piece)', 25]] as [$n, $p]) {
            ServiceItem::firstOrCreate(['category' => 'laundry', 'name' => $n], ['price' => $p, 'gst_rate' => 18, 'active' => true]);
        }
        if (\App\Models\LaundryOrder::query()->exists()) {
            return;
        }
        $price = ServiceItem::query()->where('category', 'laundry')->pluck('id', 'name');
        $inHouse = Reservation::query()->with('room')->where('status', 'checked_in')->whereNotNull('room_id')->take(2)->get();
        foreach ($inHouse as $i => $res) {
            $o = LaundryService::create(['kind' => 'guest', 'room_id' => $res->room_id, 'service' => $i ? 'express' : 'regular'], [$price['Shirt / T-shirt wash & iron'] => 3, $price['Trousers wash & iron'] => 2]);
            if ($i === 0) {
                LaundryService::advance($o, 'washing');
            }
        }
        $o = LaundryService::create(['kind' => 'walk_in', 'customer_name' => 'Mrs. Banerjee', 'customer_phone' => '9830012345', 'service' => 'regular'], [$price['Saree / dress'] => 2, $price['Suit dry clean'] => 1]);
        LaundryService::advance($o, 'ready');
        LaundryService::create(['kind' => 'hotel', 'service' => 'regular', 'linen' => ['Bed sheet' => 24, 'Bath towel' => 30, 'Pillow cover' => 24]], []);
    }

    private function store(): void
    {
        if (StockItem::query()->exists()) {
            return;
        }
        // name, category, unit, qty, min, cost
        foreach ([
            ['Bath soap (small)', 'housekeeping', 'pcs', 400, 150, 6], ['Shampoo sachet', 'housekeeping', 'pcs', 320, 150, 4], ['Toilet roll', 'housekeeping', 'pcs', 60, 80, 22],
            ['Floor cleaner 5L', 'housekeeping', 'can', 6, 4, 420], ['Bed sheet (double)', 'housekeeping', 'pcs', 90, 60, 450], ['Bath towel', 'housekeeping', 'pcs', 110, 60, 220],
            ['Basmati rice', 'kitchen', 'kg', 55, 30, 95], ['Cooking oil', 'kitchen', 'litre', 18, 20, 140], ['Paneer', 'kitchen', 'kg', 8, 5, 340], ['Chicken', 'kitchen', 'kg', 12, 10, 190],
            ['Detergent powder', 'laundry', 'kg', 25, 15, 110], ['Fabric softener', 'laundry', 'litre', 8, 10, 160],
            ['LED bulb 9W', 'maintenance', 'pcs', 30, 20, 85], ['AC gas R32', 'maintenance', 'cylinder', 2, 1, 4200], ['Door lock battery', 'maintenance', 'pcs', 12, 10, 60],
            ['Printer paper A4', 'general', 'ream', 5, 3, 260],
        ] as [$name, $cat, $unit, $qty, $min, $cost]) {
            $item = StockItem::create(['name' => $name, 'category' => $cat, 'unit' => $unit, 'min_level' => $min, 'last_cost' => $cost, 'qty' => 0]);
            StockService::move($item, (float) $qty, 'in', ['unit_cost' => $cost, 'note' => 'Opening stock']);
        }
        $sup = Supplier::create(['name' => 'Kolkata Hotel Supplies', 'contact_name' => 'A. Dutta', 'phone' => '9830011111', 'gstin' => '19AAACK1234A1Z5']);
        Supplier::create(['name' => 'Fresh Farm Foods', 'contact_name' => 'S. Paul', 'phone' => '9830022222']);
        $oil = StockItem::query()->where('name', 'Cooking oil')->first();
        $roll = StockItem::query()->where('name', 'Toilet roll')->first();
        StockService::createOrder(['supplier_id' => $sup->id, 'order_date' => today()->subDays(2)->toDateString(), 'expected_on' => today()->addDay()->toDateString()], [
            ['stock_item_id' => $roll->id, 'quantity' => 200, 'unit_cost' => 20, 'gst_rate' => 18], ['stock_item_id' => $oil->id, 'quantity' => 30, 'unit_cost' => 138, 'gst_rate' => 5],
        ]);
        $hk = User::query()->where('email', 'housekeeping@example.com')->first();
        if ($hk) {
            auth()->setUser($hk);
            StockService::request(['stock_item_id' => $roll->id, 'quantity' => 40, 'note' => 'Floors 2 and 3']);
            StockService::request(['stock_item_id' => StockItem::query()->where('name', 'Bath soap (small)')->value('id'), 'quantity' => 100]);
            auth()->logout();
        }
    }

    private function expenses(): void
    {
        if (Expense::query()->exists()) {
            return;
        }
        $dept = fn ($p) => Department::query()->where('profile', $p)->value('id');
        foreach ([
            [0, 'utilities', 18400, 'WBSEDCL', 'bank', 'accountant'], [1, 'repairs', 2600, 'Local plumber', 'cash', 'maintenance'], [2, 'supplies', 1850, 'Stationery shop', 'cash', 'front_desk'],
            [3, 'transport', 600, 'Auto fare - bank deposit', 'cash', 'accountant'], [4, 'petty_cash', 900, 'Flowers for lobby', 'cash', 'housekeeping'],
        ] as [$ago, $cat, $amt, $to, $method, $p]) {
            Expense::create(['spent_on' => today()->subDays($ago)->toDateString(), 'category' => $cat, 'amount' => $amt, 'paid_to' => $to, 'method' => $method, 'department_id' => $dept($p)]);
        }
    }
}
