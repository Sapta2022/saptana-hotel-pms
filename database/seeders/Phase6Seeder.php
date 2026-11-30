<?php

namespace Database\Seeders;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\ServiceItem;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\Seeder;

/** A starter menu, minibar/laundry/spa prices, and a few orders. */
class Phase6Seeder extends Seeder
{
    public static function menu(): void
    {
        $menu = [
            'Starters' => [['Paneer Tikka', 280, 1], ['Veg Spring Rolls', 220, 1], ['Chicken Tikka', 320, 0], ['Fish Fingers', 340, 0]],
            'Main course' => [['Butter Chicken', 380, 0], ['Dal Makhani', 260, 1], ['Kadai Paneer', 300, 1], ['Mutton Rogan Josh', 460, 0], ['Chingri Malai Curry', 520, 0], ['Veg Biryani', 280, 1], ['Chicken Biryani', 340, 0]],
            'Breads & rice' => [['Butter Naan', 60, 1], ['Tandoori Roti', 40, 1], ['Steamed Rice', 120, 1], ['Jeera Rice', 150, 1]],
            'Desserts' => [['Gulab Jamun (2)', 120, 1], ['Mishti Doi', 110, 1], ['Ice Cream Scoop', 90, 1]],
            'Beverages' => [['Masala Chai', 60, 1], ['Filter Coffee', 80, 1], ['Fresh Lime Soda', 90, 1], ['Mineral Water 1L', 40, 1], ['Cold Coffee', 140, 1]],
        ];
        $sort = 0;
        foreach ($menu as $cat => $items) {
            $c = MenuCategory::firstOrCreate(['name' => $cat], ['sort' => $sort++, 'active' => true]);
            foreach ($items as [$name, $price, $veg]) {
                MenuItem::firstOrCreate(['menu_category_id' => $c->id, 'name' => $name], ['price' => $price, 'gst_rate' => 5, 'veg' => (bool) $veg, 'available' => true]);
            }
        }
        $services = [
            ['minibar', 'Soft drink', 90], ['minibar', 'Mineral water', 40], ['minibar', 'Chips / snacks', 80], ['minibar', 'Chocolate', 120],
            ['laundry', 'Shirt / T-shirt wash & iron', 60], ['laundry', 'Trousers wash & iron', 80], ['laundry', 'Saree / dress', 150],
            ['spa', 'Head and shoulder massage (30 min)', 600], ['spa', 'Full body massage (60 min)', 1500],
            ['transport', 'Airport drop (sedan)', 900], ['transport', 'Local sightseeing (4 hrs)', 1400],
        ];
        foreach ($services as [$cat, $name, $price]) {
            ServiceItem::firstOrCreate(['category' => $cat, 'name' => $name], ['price' => $price, 'gst_rate' => 18, 'active' => true]);
        }
    }

    public function run(): void
    {
        self::menu();
        $user = User::query()->where('email', 'frontdesk@example.com')->first();
        if ($user) {
            auth()->setUser($user);
        }
        $res = Reservation::query()->where('status', 'checked_in')->whereNotNull('room_id')->orderBy('id')->first();
        if ($res) {
            $o = OrderService::open(['type' => 'room_service', 'room_id' => $res->room_id, 'notes' => 'No chilli please']);
            OrderService::addItem($o, MenuItem::where('name', 'Dal Makhani')->first(), 1);
            OrderService::addItem($o, MenuItem::where('name', 'Butter Naan')->first(), 3);
            OrderService::addItem($o, MenuItem::where('name', 'Masala Chai')->first(), 2);
            OrderService::send($o);
            OrderService::advance($o, 'served');
            OrderService::bill($o);
        }
        $t = OrderService::open(['type' => 'dine_in', 'table_label' => 'T4']);
        OrderService::addItem($t, MenuItem::where('name', 'Chicken Biryani')->first(), 2);
        OrderService::addItem($t, MenuItem::where('name', 'Fresh Lime Soda')->first(), 2);
        OrderService::send($t);
        $t2 = OrderService::open(['type' => 'dine_in', 'table_label' => 'T7']);
        OrderService::addItem($t2, MenuItem::where('name', 'Paneer Tikka')->first(), 1);
        auth()->logout();
    }
}
