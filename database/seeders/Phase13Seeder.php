<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\BlockedDate;
use App\Models\CashShift;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\NightAudit;
use App\Models\Reservation;
use App\Models\ReservationAddon;
use App\Models\Room;
use App\Models\StayGuest;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/**
 * Fills the quieter corners of the demo: a week of closed night audits, breakfast and pick-up add-ons on past stays,
 * companion guests, a maintenance block on one room, and a few closed cash-desk shifts.
 * Adds rows only; runs once per install (setup.sh guards it with storage/.seeded13).
 */
class Phase13Seeder extends Seeder
{
    public function run(): void
    {
        mt_srand(1313);
        Tenant::eachHotel(function (Hotel $h) {
            $user = User::query()->whereIn('role', ['front_desk', 'manager', 'owner'])->orderByRaw("case role when 'front_desk' then 0 when 'manager' then 1 else 2 end")->first();
            if ($user) {
                auth()->setUser($user);
            }
            $this->addons();
            $this->companions();
            $this->block();
            $this->shifts($user);
            $this->audits($user);
        });
        auth()->logout();
    }

    private function addons(): void
    {
        $breakfast = Addon::query()->where('name', 'like', 'Breakfast%')->first();
        $pickup = Addon::query()->where('name', 'like', 'Airport%')->first();
        if (! $breakfast) {
            return;
        }
        $stays = Reservation::query()->whereIn('status', ['checked_out', 'checked_in', 'confirmed'])->orderBy('id')->get();
        foreach ($stays as $i => $res) {
            if (ReservationAddon::query()->where('reservation_id', $res->id)->exists()) {
                continue;
            }
            if ($i % 2 === 0) {
                $this->add($res, $breakfast, max(1, (int) $res->adults) * max(1, $res->nights()));
            }
            if ($pickup && $i % 6 === 0) {
                $this->add($res, $pickup, 1);
            }
        }
    }

    private function add(Reservation $res, Addon $a, int $qty): void
    {
        $price = (float) ($a->price ?? 0);
        ReservationAddon::create([
            'reservation_id' => $res->id, 'addon_id' => $a->id, 'name' => $a->name, 'quantity' => $qty, 'unit_price' => $price,
            'total' => round($price * $qty, 2), 'gst_rate' => (float) ($a->gst_rate ?? 5),
        ]);
    }

    private function companions(): void
    {
        if (StayGuest::query()->exists()) {
            return;
        }
        $guests = Guest::query()->orderBy('id')->get();
        $stays = Reservation::query()->whereIn('status', ['checked_out', 'checked_in'])->orderBy('id')->limit(24)->get();
        foreach ($stays as $i => $res) {
            if ($i % 2 === 1 || $guests->count() < 2) {
                continue;
            }
            $other = $guests[($i * 3 + 1) % $guests->count()];
            if ($other->id !== $res->guest_id) {
                StayGuest::firstOrCreate(['reservation_id' => $res->id, 'guest_id' => $other->id]);
            }
        }
    }

    private function block(): void
    {
        if (BlockedDate::query()->exists()) {
            return;
        }
        $room = Room::query()->where('active', true)->orderByDesc('id')->first();
        if ($room) {
            BlockedDate::create(['room_id' => $room->id, 'room_type_id' => $room->room_type_id, 'start_date' => today()->addDays(6)->toDateString(), 'end_date' => today()->addDays(8)->toDateString(), 'reason' => 'Repainting and AC overhaul']);
        }
    }

    private function shifts(?User $user): void
    {
        if (! $user || CashShift::query()->count() > 1) {
            return;
        }
        for ($d = 6; $d >= 1; $d--) {
            $open = today()->subDays($d)->setTime(8, 0);
            $expected = 18000 + mt_rand(0, 9000);
            $diff = [0, 0, 0, -100, 0, 50][$d - 1];
            CashShift::create([
                'user_id' => $user->id, 'opened_at' => $open, 'closed_at' => $open->copy()->setTime(20, 5), 'opening_cash' => 5000,
                'expected_cash' => $expected, 'counted_cash' => $expected + $diff, 'difference' => $diff, 'note' => $diff ? 'Small difference, noted' : null,
            ]);
        }
    }

    /** Close the last week of business days, newest last, so the audit history and the "locked day" rules are visible. */
    private function audits(?User $user): void
    {
        if (NightAudit::query()->exists()) {
            return;
        }
        for ($d = 7; $d >= 1; $d--) {
            $date = today()->subDays($d);
            NightAudit::create(['business_date' => $date->toDateString(), 'run_by' => $user?->id, 'summary' => ReportService::day($date), 'locked' => true]);
        }
    }
}
