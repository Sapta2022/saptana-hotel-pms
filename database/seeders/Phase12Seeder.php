<?php

namespace Database\Seeders;

use App\Models\Expense;
use App\Models\FolioItem;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Availability;
use App\Services\BookingService;
use App\Services\FolioService;
use App\Services\OrderService;
use App\Services\Gst;
use App\Support\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo history: about six weeks of completed stays with payments and invoices, restaurant sales, a few months of
 * expenses and a busy New Year, so the dashboard, charts and reports have something to show.
 * Runs once per install (setup.sh guards it with storage/.seeded12) and never touches real data: it only adds
 * rows dated in the past, plus future bookings that respect availability.
 */
class Phase12Seeder extends Seeder
{
    private const FIRST = ['Aarav', 'Vivaan', 'Ananya', 'Ishita', 'Rohan', 'Sourav', 'Debjani', 'Subhas', 'Mitali', 'Arindam', 'Pooja', 'Nikhil', 'Rima', 'Joy', 'Sayan', 'Neha', 'Kunal', 'Tania', 'Amit', 'Shreya', 'Vikram', 'Alisha', 'Parth', 'Madhuri', 'Rakesh', 'Swati', 'Dev', 'Isha', 'Tarun', 'Lipika'];

    private const LAST = ['Sharma', 'Banerjee', 'Ghosh', 'Gupta', 'Chatterjee', 'Singh', 'Das', 'Mukherjee', 'Agarwal', 'Dutta', 'Kapoor', 'Sen', 'Khan', 'Iyer', 'Bose', 'Verma', 'Saha', 'Roy', 'Mishra', 'Paul'];

    public function run(): void
    {
        mt_srand(2026);
        Tenant::eachHotel(function (Hotel $h) {
            $user = User::query()->whereIn('role', ['front_desk', 'manager', 'owner'])->orderByRaw("case role when 'front_desk' then 0 when 'manager' then 1 else 2 end")->first();
            if ($user) {
                auth()->setUser($user);
            }
            $isFirst = $h->id === (int) Hotel::query()->orderBy('id')->value('id');
            $this->stays($isFirst ? 70 : 28);
            $this->upcoming($isFirst ? 9 : 4);
            $this->tableOrders($isFirst ? 36 : 0);
            $this->expenses();
        });
        auth()->logout();
    }

    private function guestName(int $i): array
    {
        return [self::FIRST[($i * 7) % count(self::FIRST)].' '.self::LAST[($i * 11 + 3) % count(self::LAST)], '98'.str_pad((string) (30000000 + $i * 7919), 8, '0', STR_PAD_LEFT)];
    }

    /** Completed stays over the last 45 days, each with a payment and mostly an invoice. */
    private function stays(int $count): void
    {
        $types = RoomType::query()->orderBy('sort')->get();
        if ($types->isEmpty()) {
            return;
        }
        $busy = []; // room id => date it is free again
        $sources = ['website', 'website', 'phone', 'walk_in', 'ota', 'ota', 'direct'];
        $methods = ['upi', 'card', 'cash', 'upi', 'card', 'bank'];
        for ($i = 0; $i < $count; $i++) {
            $type = $types[$i % $types->count()];
            $nights = [1, 2, 2, 3, 3, 4, 5][mt_rand(0, 6)];
            $daysAgo = mt_rand($nights + 1, 45);
            $from = today()->subDays($daysAgo);
            $to = $from->copy()->addDays($nights);
            $room = Room::query()->where('room_type_id', $type->id)->where('active', true)->inRandomOrder()
                ->get()->first(fn ($r) => ! isset($busy[$r->id]) || $busy[$r->id]->lte($from));
            if (! $room) {
                continue;
            }
            $busy[$room->id] = $to;
            [$name, $phone] = $this->guestName($i + ($type->id * 100));
            $src = $sources[$i % count($sources)];
            try {
                $res = BookingService::create([
                    'room_type_id' => $type->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(),
                    'adults' => mt_rand(1, 2), 'children' => $type->slug === 'family-suite' ? 1 : 0, 'name' => $name, 'phone' => $phone,
                    'source' => $src, 'status' => 'confirmed', 'room_id' => $room->id, 'allow_overbook' => true,
                    'ota_name' => $src === 'ota' ? ['Booking.com', 'MakeMyTrip', 'Goibibo'][$i % 3] : null,
                    'ota_reference' => $src === 'ota' ? 'OTA'.(500000 + $i * 37) : null,
                ]);
            } catch (\RuntimeException) {
                continue;
            }
            $res->update(['status' => 'checked_out', 'checked_in_at' => $from->copy()->setTime(13, mt_rand(0, 50)), 'checked_out_at' => $to->copy()->setTime(10, mt_rand(0, 50))]);
            $res->guest?->increment('stays_count');
            $res->forceFill(['created_at' => $from->copy()->subDays(mt_rand(3, 20)), 'updated_at' => $to])->saveQuietly();

            // a little extra spending on some stays
            if ($i % 3 === 0) {
                $this->folio($res, 'restaurant', 'Restaurant dinner', mt_rand(8, 18) * 100, 5, $from->copy()->addDay()->min($to->copy()->subDay()));
            }
            if ($i % 5 === 0) {
                $this->folio($res, 'laundry', 'Laundry', mt_rand(3, 8) * 100, 18, $from);
            }
            if ($i % 7 === 0) {
                $this->folio($res, 'spa', 'Spa massage', mt_rand(15, 30) * 100, 18, $from);
            }

            $invoice = null;
            if ($i % 9 !== 8) { // keep a few without an invoice to look real
                try {
                    $invoice = collect(FolioService::issueAll($res))->first();
                    if ($invoice) {
                        Invoice::withoutGlobalScopes()->whereKey($invoice->id)->update(['issued_on' => $to->toDateString(), 'created_at' => $to, 'updated_at' => $to]);
                    }
                } catch (\RuntimeException) {
                }
            }
            $due = $invoice ? (float) $invoice->grand_total : (float) $res->total_amount + (float) FolioItem::query()->where('reservation_id', $res->id)->sum('total');
            if ($due > 0) {
                Payment::create([
                    'reservation_id' => $res->id, 'type' => 'payment', 'method' => $methods[$i % count($methods)], 'status' => 'paid',
                    'amount' => round($due, 2), 'paid_at' => $to->copy()->setTime(10, 30), 'user_id' => auth()->id(), 'note' => 'Settled at check-out',
                ]);
            }
        }
        Room::query()->whereIn('status', ['occupied'])->update(['status' => 'dirty']);
    }

    private function folio(Reservation $res, string $cat, string $desc, int|float $amount, float $rate, $date): void
    {
        $tax = Gst::tax($amount, $rate);
        FolioItem::create([
            'reservation_id' => $res->id, 'category' => $cat, 'description' => $desc, 'quantity' => 1, 'unit_price' => $amount, 'amount' => $amount,
            'tax_rate' => $rate, 'tax_amount' => $tax, 'total' => round($amount + $tax, 2), 'posted_on' => $date->toDateString(), 'split_no' => 1, 'posted_by' => auth()->id(),
        ]);
    }

    /** Bookings that have not arrived yet: the next fortnight and a busy New Year. */
    private function upcoming(int $count): void
    {
        $types = RoomType::query()->orderBy('sort')->get();
        if ($types->isEmpty()) {
            return;
        }
        for ($i = 0; $i < $count; $i++) {
            $type = $types[$i % $types->count()];
            $from = $i < $count - 4 ? today()->addDays(4 + $i * 3) : \Carbon\Carbon::parse('2026-12-'.(26 + ($i % 4)));
            $to = $from->copy()->addDays($i < $count - 4 ? mt_rand(2, 4) : mt_rand(3, 5));
            if (Availability::countFor($type, $from, $to) < 1) {
                continue;
            }
            [$name, $phone] = $this->guestName(500 + $i);
            try {
                BookingService::create([
                    'room_type_id' => $type->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(),
                    'adults' => 2, 'children' => 0, 'name' => $name, 'phone' => $phone,
                    'source' => ['website', 'phone', 'ota'][$i % 3], 'status' => $i % 4 === 3 ? 'pending' : 'confirmed',
                    'ota_name' => $i % 3 === 2 ? 'MakeMyTrip' : null, 'ota_reference' => $i % 3 === 2 ? 'MMT'.(700000 + $i * 53) : null,
                ]);
            } catch (\RuntimeException) {
            }
        }
    }

    /** Restaurant bills paid at the table, spread over the last three weeks. */
    private function tableOrders(int $count): void
    {
        $items = MenuItem::query()->get();
        if ($items->isEmpty() || $count < 1) {
            return;
        }
        $methods = ['upi', 'cash', 'card', 'upi'];
        for ($i = 0; $i < $count; $i++) {
            try {
                $o = OrderService::open(['type' => 'dine_in', 'table_label' => 'T'.(1 + $i % 8)]);
                foreach ($items->random(min(mt_rand(2, 4), $items->count())) as $mi) {
                    OrderService::addItem($o, $mi, mt_rand(1, 3));
                }
                OrderService::send($o);
                OrderService::advance($o, 'served');
                OrderService::bill($o, $methods[$i % count($methods)]);
                $when = today()->subDays(mt_rand(1, 21))->setTime(mt_rand(12, 22), mt_rand(0, 59));
                Order::withoutGlobalScopes()->whereKey($o->id)->update(['billed_at' => $when, 'created_at' => $when->copy()->subMinutes(50), 'updated_at' => $when]);
                Payment::withoutGlobalScopes()->where('order_id', $o->id)->update(['paid_at' => $when, 'created_at' => $when, 'updated_at' => $when]);
            } catch (\RuntimeException) {
            }
        }
    }

    private function expenses(): void
    {
        if (Expense::query()->where('notes', 'Demo history')->exists()) {
            return;
        }
        $rows = [
            ['utilities', 'WBSEDCL electricity', 42000, 'bank'], ['utilities', 'Water and gas', 6800, 'upi'], ['supplies', 'Housekeeping supplies', 9200, 'cash'],
            ['supplies', 'Guest toiletries', 7400, 'upi'], ['maintenance', 'AC servicing', 11500, 'bank'], ['maintenance', 'Plumbing repair', 3200, 'cash'],
            ['food', 'Vegetables and grocery', 5600, 'cash'], ['food', 'Chicken and fish', 8800, 'upi'], ['marketing', 'Google Ads', 6000, 'card'],
            ['salary', 'Staff advance', 4000, 'cash'], ['other', 'Newspaper and printing', 900, 'cash'], ['supplies', 'Linen replacement', 14500, 'bank'],
        ];
        foreach ($rows as $n => [$cat, $to, $amt, $method]) {
            for ($m = 0; $m < 2; $m++) {
                Expense::create([
                    'spent_on' => today()->subDays(2 + $n * 3 + $m * 20)->toDateString(), 'category' => $cat, 'amount' => $amt + $m * 350 + $n * 40,
                    'paid_to' => $to, 'method' => $method, 'notes' => 'Demo history', 'created_by' => auth()->id(),
                ]);
            }
        }
    }
}
