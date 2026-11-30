<?php

namespace Database\Seeders;

use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Database\Seeder;

/** Sample money movements so the billing screens are not empty in a demo. */
class Phase2Seeder extends Seeder
{
    public function run(): void
    {
        $methods = ['upi', 'cash', 'card'];
        foreach (Reservation::query()->where('status', 'checked_in')->get() as $i => $res) {
            Payment::create([
                'reservation_id' => $res->id, 'type' => 'advance', 'method' => $methods[$i % 3], 'status' => 'paid',
                'amount' => round($res->total_amount * 0.3, 2), 'paid_at' => $res->checked_in_at ?? now(), 'reference' => 'DEMO'.($i + 1),
            ]);
        }
        if ($res = Reservation::query()->where('status', 'confirmed')->first()) {
            Payment::create([
                'reservation_id' => $res->id, 'type' => 'advance', 'method' => 'razorpay', 'status' => 'paid', 'demo' => true,
                'amount' => round($res->total_amount * 0.25, 2), 'paid_at' => now()->subHours(3), 'razorpay_order_id' => 'demo_seed',
            ]);
        }
    }
}
