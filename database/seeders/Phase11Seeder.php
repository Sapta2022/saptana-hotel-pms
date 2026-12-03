<?php

namespace Database\Seeders;

use App\Models\BanquetHall;
use App\Models\Hotel;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\SpaTreatment;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\BanquetService;
use App\Services\PayablesService;
use App\Services\RecipeService;
use App\Services\SpaService;
use App\Support\Departments;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/**
 * Banquet halls and events, spa treatments and bookings, supplier bills and payments, and a few costed recipes.
 * Safe to run again: every part checks before it adds.
 */
class Phase11Seeder extends Seeder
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
            $this->banquets();
            $this->spa();
            $this->payables();
            $this->recipes();
        });
    }

    private function people(Hotel $hotel): void
    {
        foreach ([['Sneha Spa', 'spa@example.com', 'spa', 'Spa manager', true], ['Tara Therapist', 'therapist@example.com', 'spa', 'Therapist', false], ['Rahul Therapist', 'therapist2@example.com', 'spa', 'Therapist', false],
            ['Bina Banquet', 'banquet@example.com', 'banquet', 'Banquet manager', true], ['Bimal Banquet', 'banquet2@example.com', 'banquet', 'Banquet captain', false]] as [$name, $email, $profile, $title, $head]) {
            if (! User::query()->where('email', $email)->exists()) {
                User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'role' => $profile, 'hotel_id' => $hotel->id, 'designation' => $title, 'is_head' => $head, 'joined_on' => today()->subMonths(4)]);
            }
        }
        Departments::seed($hotel->id);
    }

    private function banquets(): void
    {
        $grand = BanquetHall::firstOrCreate(['name' => 'Grand Ballroom'], ['capacity' => 350, 'rent' => 60000, 'active' => true]);
        $lawn = BanquetHall::firstOrCreate(['name' => 'Garden Lawn'], ['capacity' => 200, 'rent' => 35000, 'active' => true]);
        BanquetHall::firstOrCreate(['name' => 'Boardroom'], ['capacity' => 24, 'rent' => 6000, 'active' => true]);
        if (\App\Models\BanquetEvent::query()->exists()) {
            return;
        }
        $mk = fn (array $d, array $extra = []) => BanquetService::save(null, $d + ['guests' => 100, 'hall_gst' => 18, 'food_gst' => 18], $extra);
        // A wedding that is confirmed with an advance, an enquiry, a tentative corporate day and a completed, invoiced event.
        $w = $mk(['client_name' => 'Mr. & Mrs. Chatterjee', 'client_phone' => '9830098300', 'hall_id' => $grand->id, 'type' => 'wedding', 'event_date' => today()->addDays(20)->toDateString(), 'start_time' => '18:00', 'end_time' => '23:30',
            'guests' => 250, 'hall_rent' => 60000, 'plate_rate' => 1100], [['description' => 'Stage & floral decor', 'quantity' => 1, 'unit_price' => 45000, 'gst_rate' => 18], ['description' => 'DJ & sound', 'quantity' => 1, 'unit_price' => 20000, 'gst_rate' => 18]]);
        BanquetService::setStatus($w, 'confirmed');
        BanquetService::receive($w->refresh(), 100000, 'bank', 'NEFT-884211');
        $mk(['client_name' => 'Anita Sen', 'client_phone' => '9830011223', 'type' => 'birthday', 'event_date' => today()->addDays(9)->toDateString(), 'start_time' => '19:00', 'end_time' => '22:00', 'guests' => 60, 'hall_rent' => 0, 'plate_rate' => 750]);
        $c = $mk(['client_name' => 'Techwave Solutions Pvt Ltd', 'client_gstin' => '19AABCT1234F1Z8', 'client_phone' => '9831100110', 'hall_id' => $lawn->id, 'type' => 'corporate', 'event_date' => today()->addDays(6)->toDateString(),
            'start_time' => '10:00', 'end_time' => '17:00', 'guests' => 120, 'hall_rent' => 35000, 'plate_rate' => 650]);
        BanquetService::setStatus($c, 'tentative');
        $done = $mk(['client_name' => 'Rotary Club of Salt Lake', 'client_phone' => '9830077700', 'hall_id' => $grand->id, 'type' => 'conference', 'event_date' => today()->subDays(5)->toDateString(), 'start_time' => '09:00', 'end_time' => '16:00',
            'guests' => 150, 'hall_rent' => 40000, 'plate_rate' => 600]);
        BanquetService::setStatus($done, 'confirmed');
        BanquetService::receive($done->refresh(), 30000, 'upi', 'UPI-5521');
        BanquetService::setStatus($done->refresh(), 'completed');
        BanquetService::invoice($done->refresh());
    }

    private function spa(): void
    {
        foreach ([['Swedish massage (60 min)', 60, 2500], ['Deep tissue massage (60 min)', 60, 3000], ['Aromatherapy (90 min)', 90, 3800], ['Herbal facial (45 min)', 45, 1800], ['Foot reflexology (30 min)', 30, 1200], ['Couple spa package (120 min)', 120, 7500]] as [$n, $m, $p]) {
            SpaTreatment::firstOrCreate(['name' => $n], ['duration_min' => $m, 'price' => $p, 'gst_rate' => 18, 'active' => true]);
        }
        if (\App\Models\SpaBooking::query()->exists()) {
            return;
        }
        $t = SpaTreatment::query()->pluck('id', 'name');
        $ther = SpaService::therapists()->values();
        $res = Reservation::query()->with('room')->where('status', 'checked_in')->whereNotNull('room_id')->take(2)->get();
        $day = today();
        foreach ($res as $i => $r) {
            $b = SpaService::book(['kind' => 'guest', 'room_id' => $r->room_id, 'treatment_id' => $t['Swedish massage (60 min)'], 'therapist_id' => $ther[$i]->id ?? null, 'starts_at' => $day->copy()->setTime(16 + $i, 0)->toDateTimeString()]);
            if ($i === 0) {
                SpaService::charge($b);
            }
        }
        SpaService::book(['kind' => 'walk_in', 'customer_name' => 'Ritu Ghosh', 'customer_phone' => '9830055566', 'treatment_id' => $t['Herbal facial (45 min)'], 'therapist_id' => $ther[0]->id ?? null, 'starts_at' => $day->copy()->addDay()->setTime(11, 0)->toDateTimeString()]);
    }

    private function payables(): void
    {
        if (\App\Models\SupplierBill::query()->exists()) {
            return;
        }
        $a = Supplier::query()->where('name', 'Kolkata Hotel Supplies')->first() ?? Supplier::create(['name' => 'Kolkata Hotel Supplies', 'phone' => '9830011111']);
        $b = Supplier::query()->where('name', 'Fresh Farm Foods')->first() ?? Supplier::create(['name' => 'Fresh Farm Foods', 'phone' => '9830022222']);
        $a->update(['credit_days' => 30, 'opening_balance' => 12000]);
        $b->update(['credit_days' => 15]);
        $b1 = PayablesService::addBill(['supplier_id' => $a->id, 'bill_no' => 'KHS/2210', 'bill_date' => today()->subDays(52)->toDateString(), 'amount' => 38500]);
        PayablesService::addBill(['supplier_id' => $a->id, 'bill_no' => 'KHS/2288', 'bill_date' => today()->subDays(12)->toDateString(), 'amount' => 21400]);
        PayablesService::addBill(['supplier_id' => $b->id, 'bill_no' => 'FFF-901', 'bill_date' => today()->subDays(20)->toDateString(), 'amount' => 17250]);
        PayablesService::addBill(['supplier_id' => $b->id, 'bill_no' => 'FFF-933', 'bill_date' => today()->subDays(3)->toDateString(), 'amount' => 9800]);
        PayablesService::pay(['supplier_id' => $a->id, 'supplier_bill_id' => $b1->id, 'amount' => 20000, 'method' => 'bank', 'paid_on' => today()->subDays(30)->toDateString(), 'reference' => 'NEFT-771902']);
    }

    private function recipes(): void
    {
        if (\App\Models\Recipe::query()->exists()) {
            return;
        }
        $s = fn (string $n) => StockItem::query()->where('name', $n)->value('id');
        $m = fn (string $n) => MenuItem::query()->where('name', $n)->first();
        // [dish, portions, [[ingredient, qty for whole recipe, waste %]]]
        foreach ([
            ['Chicken Biryani', 4, [['Basmati rice', 0.8, 0], ['Chicken', 1.0, 10], ['Cooking oil', 0.15, 0]]],
            ['Kadai Paneer', 4, [['Paneer', 0.6, 0], ['Cooking oil', 0.08, 0]]],
            ['Steamed Rice', 5, [['Basmati rice', 0.5, 0]]],
        ] as [$dish, $portions, $lines]) {
            $item = $m($dish);
            if (! $item) {
                continue;
            }
            $rows = [];
            foreach ($lines as [$ing, $qty, $waste]) {
                if ($id = $s($ing)) {
                    $rows[] = ['stock_item_id' => $id, 'quantity' => $qty, 'waste_percent' => $waste];
                }
            }
            if ($rows) {
                RecipeService::save($item, (float) $portions, $rows);
            }
        }
    }
}
