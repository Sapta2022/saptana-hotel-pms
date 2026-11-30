<?php

namespace Database\Seeders;

use App\Models\LostFoundItem;
use App\Models\MaintenanceTicket;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\HousekeepingService;
use App\Services\MaintenanceService;
use Illuminate\Database\Seeder;

/** Housekeeping checklists and tasks, a few repair tickets, and lost-and-found items. */
class Phase5Seeder extends Seeder
{
    public function run(): void
    {
        HousekeepingService::seedDefaults();
        HousekeepingService::planDay();

        $busy = Reservation::query()->whereIn('status', ['checked_in', 'confirmed', 'pending'])->whereNotNull('room_id')->pluck('room_id')->all();
        $free = Room::query()->whereNotIn('id', $busy)->where('status', '!=', 'out_of_order')->orderByDesc('id')->get();
        $maint = User::query()->where('email', 'maintenance@example.com')->first();
        $reporter = User::query()->where('email', 'housekeeping@example.com')->first();
        if ($reporter) {
            auth()->setUser($reporter);
        }
        if ($room = $free->first()) {
            MaintenanceService::report(['title' => 'AC not cooling', 'description' => 'Compressor trips after 10 minutes', 'room_id' => $room->id, 'priority' => 'high', 'blocks_room' => true, 'assigned_to' => $maint?->id]);
        }
        if ($room = $free->skip(1)->first()) {
            MaintenanceService::report(['title' => 'Bathroom tap dripping', 'room_id' => $room->id, 'priority' => 'normal']);
        }
        MaintenanceService::report(['title' => 'Lobby spotlight flickering', 'area' => 'Lobby', 'priority' => 'low']);
        $done = MaintenanceService::report(['title' => 'Replace TV remote batteries', 'area' => 'Room 101', 'priority' => 'low']);
        MaintenanceService::resolve($done, 'Replaced batteries in all remotes on floor 1');
        auth()->logout();

        $room = Room::query()->orderBy('id')->first();
        LostFoundItem::create(['item' => 'Black umbrella', 'description' => 'Left in the lobby, kept at the front desk', 'found_on' => today()->subDays(3), 'found_by' => 'Front desk', 'status' => 'stored']);
        LostFoundItem::create(['item' => 'Phone charger (white)', 'room_id' => $room?->id, 'description' => 'USB-C, found behind the bed', 'found_on' => today()->subDays(2), 'found_by' => 'Housekeeping', 'status' => 'stored']);
        LostFoundItem::create(['item' => 'Reading glasses', 'room_id' => $room?->id, 'found_on' => today()->subDays(9), 'found_by' => 'Housekeeping', 'status' => 'returned', 'claimed_by' => 'Mr. Sen', 'returned_on' => today()->subDays(7)]);
    }
}
