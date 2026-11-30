<?php

namespace Database\Seeders;

use App\Models\CashShift;
use App\Models\Company;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\FolioService;
use Illuminate\Database\Seeder;

/** Billing sample data: extra charges on in-house guests, a closed cash shift with a small shortfall, and a company that owes money. */
class Phase4Seeder extends Seeder
{
    public function run(): void
    {
        $extras = [
            ['restaurant', 'Dinner - room service', 2, 450, 5],
            ['laundry', 'Laundry (4 items)', 1, 320, 18],
            ['minibar', 'Minibar - soft drinks', 3, 90, 18],
        ];
        foreach (Reservation::query()->where('status', 'checked_in')->orderBy('id')->limit(3)->get() as $i => $res) {
            [$cat, $desc, $qty, $price, $tax] = $extras[$i % count($extras)];
            FolioService::post($res, ['category' => $cat, 'description' => $desc, 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => $tax]);
        }

        $desk = User::query()->where('email', 'frontdesk@example.com')->first();
        $res = Reservation::query()->where('status', 'checked_in')->first();
        if ($desk && $res) {
            $shift = CashShift::create(['user_id' => $desk->id, 'opened_at' => now()->subDay()->setTime(8, 0), 'opening_cash' => 5000]);
            Payment::create(['reservation_id' => $res->id, 'type' => 'payment', 'method' => 'cash', 'status' => 'paid', 'amount' => 2000,
                'paid_at' => now()->subDay()->setTime(11, 30), 'user_id' => $desk->id, 'cash_shift_id' => $shift->id, 'note' => 'Demo']);
            $shift->update(['closed_at' => now()->subDay()->setTime(16, 0), 'expected_cash' => 7000, 'counted_cash' => 6950, 'difference' => -50, 'note' => 'Short by Rs 50']);
        }

        if ($co = Company::query()->where('name', 'Eastern Tech Pvt Ltd')->first()) {
            Payment::create(['company_id' => $co->id, 'type' => 'credit', 'method' => 'company_credit', 'status' => 'paid', 'amount' => 42000,
                'paid_at' => now()->subDays(12), 'reference' => 'Earlier stays', 'note' => 'Demo opening balance']);
            Payment::create(['company_id' => $co->id, 'type' => 'settlement', 'method' => 'bank', 'status' => 'paid', 'amount' => 20000,
                'paid_at' => now()->subDays(4), 'reference' => 'NEFT 8812', 'note' => 'Demo part payment']);
        }
    }
}
