<?php

namespace Database\Seeders;

use App\Models\HotelSubscription;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SubscriptionPlan;
use App\Services\Availability;
use App\Services\BookingService;
use App\Services\HotelProvisioner;
use App\Services\Onboarding;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/**
 * Subscription plans (PLACEHOLDER PRICES: set your own under Chain & SaaS > Plans), a subscription for the demo hotel,
 * and a second hotel with a few bookings so the chain dashboard has something to compare.
 */
class Phase9Seeder extends Seeder
{
    public function run(): void
    {
        $starter = SubscriptionPlan::create(['name' => 'Starter', 'code' => 'START', 'monthly_price' => 2999, 'max_rooms' => 15, 'modules' => ['housekeeping', 'maintenance', 'messages', 'rates'], 'active' => true]);
        $standard = SubscriptionPlan::create(['name' => 'Standard', 'code' => 'STD', 'monthly_price' => 4999, 'max_rooms' => 40,
            'modules' => ['housekeeping', 'maintenance', 'messages', 'rates', 'pos', 'services', 'audit', 'reports'], 'active' => true]);
        $pro = SubscriptionPlan::create(['name' => 'Premium', 'code' => 'PRO', 'monthly_price' => 7999, 'max_rooms' => null, 'modules' => null, 'active' => true]);

        // The demo hotel runs on the top plan, in trial, so nothing is switched off during a demo.
        $demoId = Tenant::id();
        HotelSubscription::create(['hotel_id' => $demoId, 'subscription_plan_id' => $pro->id, 'starts_on' => today()->toDateString(), 'renews_on' => today()->addDays(14)->toDateString(),
            'contract_months' => 9, 'advance_months' => 3, 'status' => 'trial', 'notes' => 'Demo hotel']);
        Onboarding::refresh();

        $made = HotelProvisioner::create([
            'name' => 'Saptana Residency Siliguri', 'city' => 'Siliguri', 'state' => 'West Bengal', 'phone' => '+91 70445 62137', 'email' => 'stay@residency.example',
            'gstin' => '19ABCDE5678F1Z2', 'manager_name' => 'Rina Manager', 'manager_email' => 'manager@siliguri.example', 'password' => 'password',
            'plan_id' => $starter->id, 'sample_rooms' => true,
        ]);

        Tenant::as($made['hotel']->id, function () {
            Onboarding::refresh();
            $types = RoomType::query()->orderBy('sort')->get()->keyBy('slug');
            foreach ([['standard-room', -2, 3, 'checked_in'], ['standard-room', -1, 2, 'checked_in'], ['deluxe-room', 0, 2, 'confirmed'], ['deluxe-room', -1, 3, 'checked_in'], ['family-suite', 2, 3, 'confirmed']] as $i => [$slug, $off, $nights, $status]) {
                $from = today()->addDays($off);
                $to = $from->copy()->addDays($nights);
                $type = $types[$slug];
                $room = $status === 'checked_in' ? Availability::freeRooms($type, $from, $to)->first() : null;
                $res = BookingService::create(['room_type_id' => $type->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(), 'adults' => 2,
                    'name' => ['Suman Ghosh', 'Alok Verma', 'Neha Gupta', 'Piyush Rai', 'Meghna Sen'][$i], 'phone' => '98300000'.(10 + $i), 'source' => 'website', 'status' => 'confirmed', 'room_id' => $room?->id]);
                if ($status === 'checked_in') {
                    $res->update(['status' => 'checked_in', 'checked_in_at' => $from->copy()->setTime(13, 0)]);
                    $room?->update(['status' => 'dirty']);
                }
            }
        });

        Tenant::set($demoId);
    }
}
