<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\MessageLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\InvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $email)
    {
        return $this->actingAs(User::where('email', $email)->firstOrFail());
    }

    private function online(string $mode = 'advance_online'): Reservation
    {
        $this->post('/book', [
            'room_type_id' => 2, 'check_in' => today()->addDays(30)->toDateString(), 'check_out' => today()->addDays(32)->toDateString(),
            'adults' => 2, 'name' => 'Pay Guest', 'phone' => '9222200000', 'email' => 'pay@example.com', 'payment_mode' => $mode,
        ]);

        return Reservation::latest('id')->first();
    }

    public function test_demo_payment_confirms_booking_and_logs_messages(): void
    {
        config(['hotel.demo_payments' => true]);
        $res = $this->online();
        $this->assertSame('pending', $res->status);
        $this->assertGreaterThan(0, (float) $res->advance_required);

        $this->get('/pay/'.$res->reference)->assertOk()->assertSee('Demo mode');
        $this->postJson('/pay/'.$res->reference.'/start')->assertOk()->assertJson(['live' => false]);
        $this->postJson('/pay/'.$res->reference.'/demo')->assertOk();

        $this->assertSame('confirmed', $res->fresh()->status);
        $this->assertEqualsWithDelta((float) $res->advance_required, $res->fresh()->paid(), 0.01);
        $this->assertTrue(MessageLog::where('reservation_id', $res->id)->where('template', 'payment_receipt')->exists());
        $this->assertTrue(MessageLog::where('reservation_id', $res->id)->where('channel', 'email')->exists());
    }

    public function test_demo_payment_is_refused_when_demo_mode_is_off(): void
    {
        config(['hotel.demo_payments' => false]);
        $res = $this->online('online');
        $this->assertSame('confirmed', $res->status);              // falls back to pay-at-hotel instead of stranding the guest
        $this->assertSame('pay_at_hotel', $res->payment_mode);
        $this->postJson('/pay/'.$res->reference.'/demo')->assertForbidden();
    }

    public function test_live_gateway_verifies_signature(): void
    {
        config(['services.razorpay.key_id' => 'rzp_test_x', 'services.razorpay.key_secret' => 'secret123']);
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_ABC'], 200)]);
        $res = $this->online('online');
        $start = $this->postJson('/pay/'.$res->reference.'/start')->assertOk()->json();
        $this->assertSame('order_ABC', $start['order_id']);
        $this->assertTrue($start['live']);

        $bad = $this->postJson('/pay/'.$res->reference.'/verify', ['payment_id' => $start['payment_id'], 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'nope']);
        $bad->assertStatus(422);
        $this->assertSame('pending', $res->fresh()->status);

        $sig = hash_hmac('sha256', 'order_ABC|pay_1', 'secret123');
        $this->postJson('/pay/'.$res->reference.'/verify', ['payment_id' => $start['payment_id'], 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => $sig])->assertOk();
        $this->assertSame('confirmed', $res->fresh()->status);
        $this->postJson('/pay/'.$res->reference.'/demo')->assertForbidden(); // no demo when live keys exist
    }

    public function test_webhook_needs_valid_signature_and_is_idempotent(): void
    {
        config(['services.razorpay.key_id' => 'k', 'services.razorpay.key_secret' => 's', 'services.razorpay.webhook_secret' => 'whsec']);
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_W1'], 200)]);
        $res = $this->online('online');
        $this->postJson('/pay/'.$res->reference.'/start');
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_W', 'order_id' => 'order_W1']]]]);

        $this->call('POST', '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'bad'], $body)->assertStatus(400);
        $this->assertSame('pending', $res->fresh()->status);

        $sig = hash_hmac('sha256', $body, 'whsec');
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $sig], $body)->assertOk();
        }
        $this->assertSame('confirmed', $res->fresh()->status);
        $this->assertSame(1, Payment::where('razorpay_order_id', 'order_W1')->where('status', 'paid')->count());
    }

    public function test_invoice_numbers_are_sequential_and_gst_adds_up(): void
    {
        $this->as('manager@example.com');
        $a = Reservation::where('status', 'checked_in')->first();
        $b = Reservation::where('status', 'confirmed')->first();
        \App\Support\Tenant::set(1);
        $i1 = InvoiceService::issue($a);
        $i2 = InvoiceService::issue($b, null, 1, ['name' => 'Acme Ltd', 'gstin' => '19AAACA1234A1Z5']);
        $fy = \App\Services\Gst::finYear(today());
        $this->assertSame("INV/$fy/00001", $i1->number);
        $this->assertSame("INV/$fy/00002", $i2->number);
        $this->assertEqualsWithDelta((float) $a->billTotal(), (float) $i1->grand_total, 0.05); // room + add-ons + folio extras
        $this->assertEqualsWithDelta($i1->taxable_total + $i1->tax_total, (float) $i1->grand_total, 0.01);
        $this->assertSame('Acme Ltd', $i2->bill_to_name);

        $this->expectException(\RuntimeException::class);
        InvoiceService::issue($a); // already invoiced
    }

    public function test_void_keeps_number_and_allows_reissue_with_next_number(): void
    {
        $this->as('manager@example.com');
        $res = Reservation::where('status', 'confirmed')->first();
        \App\Support\Tenant::set(1);
        $i1 = InvoiceService::issue($res);
        InvoiceService::void($i1, 'Wrong GSTIN');
        $i2 = InvoiceService::issue($res);
        $this->assertNotSame($i1->number, $i2->number);
        $this->assertSame(2, Invoice::count());
        $this->assertSame('void', $i1->fresh()->status);
    }

    public function test_desk_payment_refund_guard_and_screens(): void
    {
        $this->as('frontdesk@example.com');
        $res = Reservation::where('status', 'confirmed')->first();
        $this->post("/admin/reservations/{$res->id}/payments", ['amount' => 500, 'method' => 'cash', 'type' => 'payment'])->assertSessionHas('ok');
        $this->post("/admin/reservations/{$res->id}/payments", ['amount' => 99999, 'method' => 'cash', 'type' => 'refund'])->assertSessionHas('err');
        foreach (['/admin/billing', '/admin/payments', '/admin/messages', '/admin/r/message-templates', "/admin/reservations/{$res->id}"] as $u) {
            $this->get($u)->assertOk();
        }
        $this->post("/admin/reservations/{$res->id}/invoice")->assertRedirect();
        $inv = Invoice::latest('id')->first();
        $this->get("/admin/invoices/{$inv->id}")->assertOk()->assertSee('TAX INVOICE')->assertSee('Amount in words');
        $this->get(\Illuminate\Support\Facades\URL::signedRoute('invoice.public', $inv))->assertOk();
        $this->get("/invoice/{$inv->id}/view")->assertForbidden();
    }

    public function test_csv_export_and_formula_guard(): void
    {
        $this->as('manager@example.com');
        \App\Support\Tenant::set(1);
        \App\Models\Guest::create(['name' => '=HYPERLINK("http://x")', 'phone' => '9']);
        $csv = $this->get('/admin/export/guests.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Reference', $this->get('/admin/export/reservations.csv')->streamedContent());
        $this->as('housekeeping@example.com')->get('/admin/export/reservations.csv')->assertForbidden();
    }

    public function test_whatsapp_link_and_nightly_reminders(): void
    {
        $this->as('frontdesk@example.com');
        $res = Reservation::where('status', 'confirmed')->whereHas('guest')->first();
        $r = $this->get("/admin/reservations/{$res->id}/whatsapp/booking_confirmation");
        $r->assertRedirect();
        $this->assertStringStartsWith('https://wa.me/91', $r->headers->get('Location'));

        $res->update(['check_in' => today()->addDay(), 'check_out' => today()->addDays(3)]);
        $this->artisan('hotel:nightly')->assertSuccessful();
        $count = MessageLog::where('reservation_id', $res->id)->where('template', 'reminder')->count();
        $this->artisan('hotel:nightly')->assertSuccessful();
        $this->assertGreaterThan(0, $count);
        $this->assertSame($count, MessageLog::where('reservation_id', $res->id)->where('template', 'reminder')->count());
    }

    public function test_unpaid_online_hold_is_released(): void
    {
        config(['hotel.demo_payments' => true]);
        $res = $this->online();
        $res->forceFill(['created_at' => now()->subHours(30)])->save();
        $this->artisan('hotel:nightly')->assertSuccessful();
        $this->assertSame('cancelled', $res->fresh()->status);
    }
}
