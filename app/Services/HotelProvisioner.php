<?php

namespace App\Services;

use App\Models\Hotel;
use App\Models\HotelSubscription;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tenant;
use Database\Seeders\Phase6Seeder;
use Illuminate\Support\Str;

/** Sets up a new hotel in one go: the hotel, its manager login, message templates, checklists, menu, a plan and the go-live checklist. */
class HotelProvisioner
{
    /**
     * @param  array  $d  name, city, state, phone, email, gstin, domain, manager_name, manager_email, password (optional),
     *                    plan_id, sample_rooms (bool)
     * @return array{hotel: Hotel, manager: User, password: string}
     */
    public static function create(array $d): array
    {
        $slug = Str::slug($d['name']) ?: 'hotel';
        $base = $slug;
        for ($i = 2; Hotel::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }
        $hotel = Hotel::create([
            'name' => $d['name'], 'slug' => $slug, 'domain' => ($d['domain'] ?? null) ?: null, 'city' => $d['city'] ?? null, 'state' => $d['state'] ?? null,
            'phone' => $d['phone'] ?? null, 'whatsapp' => $d['phone'] ?? null, 'email' => $d['email'] ?? null, 'gstin' => ($d['gstin'] ?? null) ?: null,
            'tagline' => 'Book direct for the best rate.', 'cancellation_policy' => 'Free cancellation up to 48 hours before arrival. Later cancellations are charged the first night.',
            'free_cancel_days' => 2, 'advance_percent' => 25,
        ]);
        $password = $d['password'] ?? Str::password(10, symbols: false);

        $manager = Tenant::as($hotel->id, function () use ($hotel, $d, $password) {
            $manager = User::create(['name' => $d['manager_name'], 'email' => $d['manager_email'], 'password' => $password, 'role' => 'manager', 'hotel_id' => $hotel->id]);
            \App\Support\Departments::seed($hotel->id);
            Messenger::seedDefaults($hotel);
            HousekeepingService::seedDefaults();
            Phase6Seeder::menu();
            if (! empty($d['sample_rooms'])) {
                self::sampleRooms();
            }
            Onboarding::seed();
            if (! empty($d['plan_id']) && ($plan = SubscriptionPlan::query()->find($d['plan_id']))) {
                HotelSubscription::create(['hotel_id' => $hotel->id, 'subscription_plan_id' => $plan->id, 'starts_on' => today()->toDateString(),
                    'renews_on' => today()->addDays(14)->toDateString(), 'contract_months' => 9, 'advance_months' => 3, 'status' => 'trial']);
            }
            Activity::log('hotel.created', $hotel, 'Hotel "'.$hotel->name.'" set up');

            return $manager;
        });

        return ['hotel' => $hotel, 'manager' => $manager, 'password' => $password];
    }

    /** Three room types with a few rooms each, so a new hotel has something to book. Edit or delete them in Hotel setup. */
    public static function sampleRooms(): void
    {
        foreach ([
            ['Standard Room', 'standard-room', 2200, 2, 1, ['AC', 'Wi-Fi', 'TV'], '10', 4],
            ['Deluxe Room', 'deluxe-room', 3200, 2, 1, ['AC', 'Wi-Fi', 'Smart TV', 'Work desk'], '20', 4],
            ['Family Suite', 'family-suite', 5200, 4, 2, ['AC', 'Wi-Fi', 'Two beds', 'Sofa'], '30', 2],
        ] as $i => [$name, $slug, $rate, $ad, $ch, $am, $prefix, $count]) {
            $t = RoomType::create(['name' => $name, 'slug' => $slug, 'base_rate' => $rate, 'max_adults' => $ad, 'max_children' => $ch, 'amenities' => $am, 'sort' => $i]);
            for ($n = 1; $n <= $count; $n++) {
                Room::create(['room_type_id' => $t->id, 'number' => $prefix.$n, 'floor' => substr($prefix, 0, 1), 'status' => 'clean']);
            }
        }
    }
}
