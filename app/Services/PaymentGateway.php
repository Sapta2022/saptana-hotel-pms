<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Reservation;
use App\Support\Activity;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Razorpay over its plain REST API (no SDK to install). With no keys the gateway runs in demo mode,
 * which is only allowed when HOTEL_DEMO_PAYMENTS=true, so a live hotel can never "take" fake money.
 */
class PaymentGateway
{
    public static function live(): bool
    {
        return filled(config('services.razorpay.key_id')) && filled(config('services.razorpay.key_secret'));
    }

    public static function available(): bool
    {
        return self::live() || (bool) config('hotel.demo_payments');
    }

    /** Amount a guest is asked to pay online for this booking. */
    public static function amountDue(Reservation $res): float
    {
        $due = $res->payment_mode === 'online' ? (float) $res->total_amount : (float) $res->advance_required;

        return max(0, round(min($due, $res->balance()), 2));
    }

    public static function createOrder(Reservation $res): Payment
    {
        $amount = self::amountDue($res);
        if ($amount <= 0) {
            throw new RuntimeException('Nothing is due for this booking.');
        }
        if (! self::available()) {
            throw new RuntimeException('Online payment is not set up for this hotel.');
        }

        $payment = Payment::create([
            'reservation_id' => $res->id, 'type' => $res->payment_mode === 'online' ? 'payment' : 'advance',
            'method' => 'razorpay', 'status' => 'created', 'amount' => $amount, 'reference' => $res->reference,
            'demo' => ! self::live(),
        ]);

        if (self::live()) {
            $r = Http::withBasicAuth(config('services.razorpay.key_id'), config('services.razorpay.key_secret'))
                ->post('https://api.razorpay.com/v1/orders', [
                    'amount' => (int) round($amount * 100), 'currency' => 'INR', 'receipt' => $res->reference,
                    'notes' => ['reservation' => $res->reference, 'hotel_id' => (string) Tenant::id()],
                ]);
            if (! $r->successful()) {
                $payment->update(['status' => 'failed', 'note' => 'Order failed: '.$r->status()]);
                throw new RuntimeException('The payment gateway did not accept the order. Please try again.');
            }
            $payment->update(['razorpay_order_id' => $r->json('id')]);
        } else {
            $payment->update(['razorpay_order_id' => 'demo_'.$payment->id]);
        }

        return $payment;
    }

    /** Checks the signature Razorpay returns to the browser, then marks the payment paid. */
    public static function verify(Payment $payment, string $paymentId, string $signature): bool
    {
        if (! self::live()) {
            return false;
        }
        $expected = hash_hmac('sha256', $payment->razorpay_order_id.'|'.$paymentId, config('services.razorpay.key_secret'));
        if (! hash_equals($expected, $signature)) {
            return false;
        }
        $payment->update(['razorpay_payment_id' => $paymentId, 'razorpay_signature' => $signature]);
        self::markPaid($payment);

        return true;
    }

    public static function webhookValid(string $rawBody, ?string $signature): bool
    {
        $secret = config('services.razorpay.webhook_secret');

        return $secret && $signature && hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /** Safe to call twice (browser return and webhook can both arrive). */
    public static function markPaid(Payment $payment): void
    {
        if ($payment->status === 'paid') {
            return;
        }
        $payment->update(['status' => 'paid', 'paid_at' => now()]);
        $res = $payment->reservation;
        if (! $res) {
            return;
        }
        if ($res->status === 'pending') {
            $res->update(['status' => 'confirmed']);
        }
        Activity::log('payment.received', $payment, 'Received '.\App\Support\Money::inr($payment->amount).' for '.$res->reference.($payment->demo ? ' (demo)' : ''));
        Activity::notify('Payment received', $res->reference.' - '.\App\Support\Money::inr($payment->amount), '/admin/reservations/'.$res->id, 'front_desk');
        Messenger::send('payment_receipt', $res, ['amount' => \App\Support\Money::inr($payment->amount)]);
        Messenger::send('booking_confirmation', $res);
    }
}
