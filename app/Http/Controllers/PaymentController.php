<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Reservation;
use App\Services\PaymentGateway;
use App\Support\Tenant;
use Illuminate\Http\Request;
use RuntimeException;

class PaymentController extends Controller
{
    private function res(string $ref): Reservation
    {
        return Reservation::query()->with(['roomType', 'guest'])->where('reference', $ref)->firstOrFail();
    }

    public function show(string $reference)
    {
        $res = $this->res($reference);
        if ($res->status === 'cancelled' || $res->balance() <= 0 || PaymentGateway::amountDue($res) <= 0) {
            return redirect()->route('confirmed', $reference);
        }

        return view('public.pay', [
            'res' => $res, 'amount' => PaymentGateway::amountDue($res),
            'live' => PaymentGateway::live(), 'available' => PaymentGateway::available(),
            'keyId' => config('services.razorpay.key_id'),
        ]);
    }

    /** Creates the gateway order. Returns what the browser needs to open the checkout. */
    public function start(string $reference)
    {
        $res = $this->res($reference);
        try {
            $p = PaymentGateway::createOrder($res);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'payment_id' => $p->id, 'order_id' => $p->razorpay_order_id, 'amount' => (int) round($p->amount * 100),
            'live' => ! $p->demo, 'key' => config('services.razorpay.key_id'),
            'name' => Tenant::hotel()->name, 'description' => 'Booking '.$res->reference,
            'prefill' => ['name' => $res->guest?->name, 'contact' => $res->guest?->phone, 'email' => $res->guest?->email],
        ]);
    }

    public function verify(Request $r, string $reference)
    {
        $res = $this->res($reference);
        $d = $r->validate(['payment_id' => 'required|integer', 'razorpay_payment_id' => 'required|string', 'razorpay_signature' => 'required|string']);
        $p = Payment::query()->where('reservation_id', $res->id)->findOrFail($d['payment_id']);
        $ok = PaymentGateway::verify($p, $d['razorpay_payment_id'], $d['razorpay_signature']);

        return response()->json(['ok' => $ok, 'redirect' => route('confirmed', $reference)], $ok ? 200 : 422);
    }

    /** Demo only: pretend the guest paid. Refused unless demo payments are switched on and no live keys exist. */
    public function demo(Request $r, string $reference)
    {
        abort_if(PaymentGateway::live() || ! config('hotel.demo_payments'), 403);
        $res = $this->res($reference);
        $p = Payment::query()->where('reservation_id', $res->id)->where('demo', true)->where('status', 'created')->latest('id')->firstOrFail();
        PaymentGateway::markPaid($p);

        return response()->json(['ok' => true, 'redirect' => route('confirmed', $reference)]);
    }

    public function payAtHotel(string $reference)
    {
        $res = $this->res($reference);
        if ($res->status === 'pending') {
            $res->update(['payment_mode' => 'pay_at_hotel', 'status' => 'confirmed', 'advance_required' => 0]);
            \App\Services\Messenger::send('booking_confirmation', $res);
        }

        return redirect()->route('confirmed', $reference)->with('ok', 'You will pay at the hotel.');
    }

    /** Razorpay calls this when a payment is captured, even if the guest closed the browser. */
    public function webhook(Request $r)
    {
        if (! PaymentGateway::webhookValid($r->getContent(), $r->header('X-Razorpay-Signature'))) {
            return response('invalid signature', 400);
        }
        $event = $r->input('event');
        $orderId = data_get($r->input('payload'), 'payment.entity.order_id');
        $payId = data_get($r->input('payload'), 'payment.entity.id');
        if (in_array($event, ['payment.captured', 'order.paid'], true) && $orderId) {
            $p = Payment::withoutGlobalScopes()->where('razorpay_order_id', $orderId)->first();
            if ($p) {
                Tenant::set($p->hotel_id);
                $p->update(['razorpay_payment_id' => $payId ?: $p->razorpay_payment_id]);
                PaymentGateway::markPaid($p);
            }
        }

        return response('ok');
    }
}
