<?php

namespace Database\Seeders;

use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\Availability;
use App\Services\BookingService;
use Illuminate\Database\Seeder;

/** Front-desk sample data: ID details, a foreign guest with a Form C clock running, a VIP and a do-not-accept guest. */
class Phase3Seeder extends Seeder
{
    public function run(): void
    {
        foreach (Reservation::query()->with('guest')->where('status', 'checked_in')->get() as $i => $r) {
            $r->guest?->update(['id_type' => 'aadhaar', 'id_number' => 'XXXX-XXXX-'.(1000 + $i), 'city' => 'Mumbai']);
        }
        Guest::query()->where('name', 'Kavita Rao')->update(['vip' => true, 'notes' => 'Prefers a quiet room, feather-free pillows.']);
        Guest::create(['name' => 'Rakesh Verma', 'phone' => '9899999999', 'blacklisted' => true, 'blacklist_reason' => 'Damaged room and left unpaid dues (2025)']);

        // A foreign guest who checked in 20 hours ago: Form C is due in about 4 hours.
        $type = RoomType::query()->where('slug', 'deluxe-room')->first();
        $from = today()->subDay();
        $to = today()->addDays(2);
        $room = Availability::freeRooms($type, $from, $to)->first();
        if ($room) {
            $res = BookingService::create([
                'room_type_id' => $type->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(), 'adults' => 1,
                'name' => 'Jean Dupont', 'phone' => '+33612345678', 'email' => 'jean.dupont@example.com', 'source' => 'ota', 'ota_name' => 'Booking.com',
                'ota_reference' => 'BDC918273', 'room_id' => $room->id, 'nationality' => 'French', 'is_foreign' => true,
            ]);
            $res->guest->update([
                'nationality' => 'French', 'is_foreign' => true, 'passport_no' => 'FR1234567', 'passport_expiry' => today()->addYears(4), 'date_of_birth' => '1988-04-12',
                'visa_no' => 'EV9988776', 'visa_type' => 'e-Tourist', 'visa_expiry' => today()->addDays(40), 'arrived_india_on' => today()->subDays(3),
                'arrived_from' => 'Paris, France', 'next_destination' => 'Darjeeling', 'purpose_of_visit' => 'Tourism',
            ]);
            $at = now()->subHours(20);
            $res->update(['status' => 'checked_in', 'checked_in_at' => $at, 'form_c_status' => 'pending', 'form_c_due_at' => $at->copy()->addHours(24)]);
            $room->update(['status' => 'dirty']);
        }
    }
}
