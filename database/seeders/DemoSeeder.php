<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Models\User;
use App\Services\BookingService;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/** Sample hotel for demos. Safe to run on an empty database only. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::create([
            'name' => 'Grand Saptana', 'slug' => 'grand-saptana',
            'tagline' => 'Comfortable rooms in the heart of Kolkata. Book direct for the best rate.',
            'about' => 'Grand Saptana is a 17-room boutique hotel close to the airport and the city centre. Clean rooms, quick Wi-Fi, a multi-cuisine restaurant and a front desk that never sleeps.',
            'address' => '12 Lake View Road', 'city' => 'Kolkata', 'state' => 'West Bengal',
            'phone' => '+91 70445 62136', 'whatsapp' => '+91 70445 62136', 'email' => 'stay@grandsaptana.example',
            'gstin' => '19ABCDE1234F1Z5', 'checkin_time' => '12:00', 'checkout_time' => '11:00',
            'cancellation_policy' => 'Free cancellation up to 48 hours before arrival. Later cancellations are charged the first night.',
            'free_cancel_days' => 2, 'advance_percent' => 25,
        ]);
        Tenant::set($hotel->id);
        \App\Services\Messenger::seedDefaults($hotel);

        // Staff logins (password for all: "password")
        User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'password', 'role' => 'owner', 'hotel_id' => $hotel->id]);
        foreach ([
            ['Meera Manager', 'manager@example.com', 'manager'], ['Farid Front Desk', 'frontdesk@example.com', 'front_desk'],
            ['Hema Housekeeping', 'housekeeping@example.com', 'housekeeping'], ['Kiran Kitchen', 'kitchen@example.com', 'kitchen'],
            ['Manoj Maintenance', 'maintenance@example.com', 'maintenance'], ['Anita Accounts', 'accounts@example.com', 'accountant'],
            ['Sam Staff', 'staff@example.com', 'staff'],
        ] as [$n, $e, $r]) {
            User::create(['name' => $n, 'email' => $e, 'password' => 'password', 'role' => $r, 'hotel_id' => $hotel->id]);
        }

        // Room types and rooms
        $types = [];
        foreach ([
            ['Standard Double', 'standard-double', 2800, 2, 1, ['AC', 'Wi-Fi', 'TV', 'Hot water'], 'Cosy AC room with a queen bed.', '10', 6],
            ['Deluxe Room', 'deluxe-room', 4200, 2, 1, ['AC', 'Wi-Fi', 'Smart TV', 'Mini fridge', 'Work desk'], 'Larger room with a sitting corner and city view.', '20', 6],
            ['Family Suite', 'family-suite', 6500, 3, 2, ['AC', 'Wi-Fi', 'Two beds', 'Sofa', 'Bathtub'], 'Two-bed suite for families.', '30', 3],
            ['Premium Suite', 'premium-suite', 9000, 2, 2, ['AC', 'Wi-Fi', 'Lounge', 'Bathtub', 'Breakfast included'], 'Our best room, with a private lounge.', '40', 2],
        ] as $i => [$name, $slug, $rate, $ad, $ch, $am, $desc, $floorPrefix, $count]) {
            $t = RoomType::create(['name' => $name, 'slug' => $slug, 'base_rate' => $rate, 'max_adults' => $ad, 'max_children' => $ch, 'amenities' => $am, 'description' => $desc, 'sort' => $i]);
            for ($n = 1; $n <= $count; $n++) {
                Room::create(['room_type_id' => $t->id, 'number' => $floorPrefix.$n, 'floor' => substr($floorPrefix, 0, 1), 'status' => 'clean']);
            }
            $types[$slug] = $t;
        }

        // Seasons and weekends
        SeasonalRate::create(['name' => 'New Year', 'start_date' => '2026-12-24', 'end_date' => '2027-01-02', 'percent_change' => 40]);
        SeasonalRate::create(['name' => 'Weekend', 'start_date' => '2026-12-01', 'end_date' => '2027-03-31', 'percent_change' => 15, 'days_of_week' => '5,6']);

        // Extras, coupons, offers
        Addon::create(['name' => 'Breakfast', 'price' => 350, 'charge_type' => 'per_person', 'gst_rate' => 5]);
        Addon::create(['name' => 'Airport pickup', 'price' => 900, 'charge_type' => 'per_stay', 'gst_rate' => 18]);
        Addon::create(['name' => 'Extra bed', 'price' => 800, 'charge_type' => 'per_night', 'gst_rate' => 5]);
        Coupon::create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10, 'min_nights' => 1]);
        Coupon::create(['code' => 'STAY3', 'type' => 'percent', 'value' => 15, 'min_nights' => 3]);
        Coupon::create(['code' => 'FLAT500', 'type' => 'fixed', 'value' => 500, 'min_nights' => 2]);
        Offer::create(['title' => 'Stay 3 nights, save 15%', 'description' => 'Book three or more nights directly and save.', 'badge' => 'Save 15%', 'coupon_code' => 'STAY3']);
        Offer::create(['title' => 'Welcome offer', 'description' => '10% off your first direct booking.', 'badge' => '10% off', 'coupon_code' => 'WELCOME10']);

        Company::create(['name' => 'Eastern Tech Pvt Ltd', 'type' => 'corporate', 'gstin' => '19AAAPL1234C1ZV', 'contact_name' => 'R. Sen', 'phone' => '9830000001', 'credit_limit' => 100000]);
        Company::create(['name' => 'Bengal Holidays', 'type' => 'agent', 'contact_name' => 'S. Das', 'phone' => '9830000002', 'commission_percent' => 10]);

        // Sample guests and bookings around today so the dashboard and chart look alive
        $people = [
            ['Arjun Mehta', '9811111111'], ['Priya Nair', '9822222222'], ['Rahul Bose', '9833333333'], ['Sneha Roy', '9844444444'],
            ['Imran Sheikh', '9855555555'], ['Kavita Rao', '9866666666'], ['Deepak Jain', '9877777777'], ['Tanvi Shah', '9888888888'],
        ];
        $plan = [
            // [person, type, startOffset, nights, status, assign room?, source]
            [0, 'standard-double', -2, 4, 'checked_in', true, 'website'],
            [1, 'deluxe-room', -1, 2, 'checked_in', true, 'phone'],
            [2, 'deluxe-room', 0, 2, 'confirmed', false, 'website'],
            [3, 'family-suite', 0, 3, 'confirmed', false, 'website'],
            [4, 'standard-double', -3, 3, 'checked_in', true, 'walk_in'],
            [5, 'premium-suite', 2, 2, 'confirmed', true, 'phone'],
            [6, 'standard-double', 3, 2, 'pending', false, 'website'],
            [7, 'deluxe-room', 5, 4, 'confirmed', false, 'ota'],
        ];
        foreach ($plan as [$p, $slug, $off, $nights, $status, $assign, $src]) {
            $from = today()->addDays($off);
            $to = $from->copy()->addDays($nights);
            $type = $types[$slug];
            $room = $assign ? \App\Services\Availability::freeRooms($type, $from, $to)->first() : null;
            $res = BookingService::create([
                'room_type_id' => $type->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(),
                'adults' => 2, 'children' => 0, 'name' => $people[$p][0], 'phone' => $people[$p][1],
                'source' => $src, 'status' => $status === 'checked_in' ? 'confirmed' : $status, 'room_id' => $room?->id,
                'ota_name' => $src === 'ota' ? 'Booking.com' : null, 'ota_reference' => $src === 'ota' ? 'BDC'.rand(100000, 999999) : null,
            ]);
            if ($status === 'checked_in') {
                $res->update(['status' => 'checked_in', 'checked_in_at' => $from->copy()->setTime(13, 0)]);
                $room?->update(['status' => 'dirty']);
            }
        }

        // Later phases add their own sample data.
        foreach (['Phase2Seeder', 'Phase3Seeder', 'Phase4Seeder', 'Phase5Seeder', 'Phase6Seeder', 'Phase7Seeder', 'Phase8Seeder', 'Phase9Seeder', 'Phase10Seeder', 'Phase11Seeder'] as $class) {
            $fq = 'Database\\Seeders\\'.$class;
            if (class_exists($fq)) {
                $this->call($fq);
            }
        }

        // Six weeks of demo history. Skipped in tests, which seed this database once per test.
        if (! app()->runningUnitTests() && class_exists(Phase12Seeder::class)) {
            $this->call(Phase12Seeder::class);
            $this->call(Phase13Seeder::class);
        }

        Tenant::reset();
    }
}
