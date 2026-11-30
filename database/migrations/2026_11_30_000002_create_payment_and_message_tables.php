<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every rupee in or out: advances, folio payments, refunds, credit-account settlements.
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('reservation_id')->nullable()->index();
            $t->foreignId('company_id')->nullable()->index();
            $t->foreignId('invoice_id')->nullable()->index();
            $t->foreignId('cash_shift_id')->nullable()->index();
            $t->foreignId('user_id')->nullable();
            $t->string('type', 10)->default('payment'); // payment, advance, refund
            // cash, card, upi, bank, razorpay, credit (billed to a company account)
            $t->string('method', 20)->default('cash');
            $t->string('status', 20)->default('paid'); // created, paid, failed, refunded
            $t->decimal('amount', 12, 2);
            $t->string('reference')->nullable();
            $t->string('razorpay_order_id')->nullable()->index();
            $t->string('razorpay_payment_id')->nullable();
            $t->string('razorpay_signature')->nullable();
            $t->boolean('demo')->default(false); // true when no Razorpay keys exist
            $t->text('note')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });

        Schema::create('message_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('reservation_id')->nullable()->index();
            $t->foreignId('guest_id')->nullable();
            $t->string('channel', 12); // email, whatsapp, sms
            $t->string('template', 40)->nullable();
            $t->string('to');
            $t->string('subject')->nullable();
            $t->text('body');
            $t->string('status', 12)->default('queued'); // queued, sent, logged, failed
            $t->string('error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('key', 40);       // booking_confirmation, reminder, cancellation, invoice, thank_you
            $t->string('channel', 12);   // email, whatsapp
            $t->string('subject')->nullable();
            $t->text('body');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['hotel_id', 'key', 'channel']);
        });

        // Sequential invoice numbers per hotel and financial year. Rows are never deleted.
        Schema::create('invoice_sequences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('fin_year', 9); // 2026-27
            $t->unsignedInteger('last_number')->default(0);
            $t->unique(['hotel_id', 'fin_year']);
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('number', 30);
            $t->foreignId('reservation_id')->nullable()->index();
            $t->foreignId('guest_id')->nullable();
            $t->foreignId('company_id')->nullable();
            $t->unsignedTinyInteger('split_no')->default(1);
            $t->string('bill_to_name');
            $t->string('bill_to_gstin')->nullable();
            $t->string('bill_to_address')->nullable();
            $t->date('issued_on');
            $t->decimal('taxable_total', 12, 2)->default(0);
            $t->decimal('tax_total', 12, 2)->default(0);
            $t->decimal('grand_total', 12, 2)->default(0);
            $t->json('lines')->nullable();      // frozen copy of the billed lines
            $t->json('tax_breakup')->nullable(); // [{rate, taxable, cgst, sgst}]
            $t->string('status', 12)->default('issued'); // issued, void
            $t->string('void_reason')->nullable();
            $t->timestamps();
            $t->unique(['hotel_id', 'number']);
        });
    }

    public function down(): void
    {
        foreach (['invoices', 'invoice_sequences', 'message_templates', 'message_logs', 'payments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
