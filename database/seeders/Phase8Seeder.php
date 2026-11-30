<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\GroupBlock;
use App\Models\IcalFeed;
use App\Models\Package;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\ChannelManager;
use App\Services\GroupBlockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Rate plans, packages, a group block, calendar links and a demo-mode channel link. */
class Phase8Seeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->orderBy('id')->first();
        foreach ([
            ['Member rate', 'MEMBER', 'member', null, -10, null, true, 1, null],
            ['Breakfast included', 'BB', 'standard', 'CP', 8, null, true, 1, null],
            ['Non-refundable saver', 'NONREF', 'non_refundable', 'EP', -15, null, false, 1, null],
            ['Corporate rate', 'CORP', 'corporate', 'CP', -12, null, true, 1, $company?->id],
            ['Weekly stay (7+ nights)', 'WEEK', 'standard', 'EP', -20, null, true, 7, null],
        ] as [$name, $code, $kind, $meal, $pct, $fixed, $refundable, $min, $co]) {
            RatePlan::create(['name' => $name, 'code' => $code, 'kind' => $kind, 'meal_plan' => $meal, 'percent_change' => $pct, 'fixed_rate' => $fixed,
                'refundable' => $refundable, 'min_nights' => $min, 'company_id' => $co, 'public' => $co === null, 'active' => true]);
        }

        $deluxe = RoomType::query()->orderBy('sort')->skip(1)->first() ?? RoomType::query()->orderBy('sort')->first();
        Package::create(['name' => 'Weekend Getaway', 'description' => 'Two relaxed nights with breakfast and a dinner for two in our restaurant.', 'room_type_id' => $deluxe?->id, 'nights' => 2, 'price' => 6999,
            'inclusions' => ['Daily breakfast', 'Dinner for two', 'Late check-out until 2 pm'], 'active' => true]);
        Package::create(['name' => 'Romantic Stay', 'description' => 'One night with a decorated room, cake and candle-light dinner.', 'room_type_id' => null, 'nights' => 1, 'price' => 4999,
            'inclusions' => ['Room decoration', 'Cake', 'Candle-light dinner'], 'active' => true]);

        if ($deluxe) {
            GroupBlockService::create(['name' => 'Sen wedding party', 'room_type_id' => $deluxe->id, 'rooms' => 3, 'start_date' => today()->addDays(21)->toDateString(),
                'end_date' => today()->addDays(23)->toDateString(), 'release_date' => today()->addDays(10)->toDateString(), 'rate' => round((float) $deluxe->base_rate * 0.9),
                'company_id' => null, 'notes' => 'Wedding in the banquet hall. Guest list due a week before.']);
        }

        foreach (RoomType::query()->orderBy('sort')->limit(2)->get() as $i => $t) {
            IcalFeed::create(['room_type_id' => $t->id, 'channel_name' => $i === 0 ? 'Airbnb' : 'Booking.com', 'import_url' => null, 'export_token' => Str::random(40), 'active' => true]);
        }

        // Demo mode: pushes are logged, nothing leaves the server.
        $c = \App\Models\ChannelConnection::create(['provider' => 'demo', 'status' => 'demo', 'property_id' => 'DEMO-001', 'webhook_token' => Str::random(40), 'auto_push' => true]);
        ChannelManager::pushAll();
        ChannelManager::receive(['channel' => 'MakeMyTrip', 'action' => 'new', 'reference' => 'MMT482913', 'room_type_id' => $deluxe?->id, 'check_in' => today()->addDays(4)->toDateString(),
            'check_out' => today()->addDays(6)->toDateString(), 'guest_name' => 'Ananya Roy', 'amount' => 6400]);
    }
}
