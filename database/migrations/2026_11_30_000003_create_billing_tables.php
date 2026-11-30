<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The folio: every charge on a stay, one row per line.
        Schema::create('folio_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('reservation_id')->index();
            $t->foreignId('invoice_id')->nullable()->index();
            $t->foreignId('order_id')->nullable()->index();
            // room, food, laundry, minibar, spa, addon, transport, other
            $t->string('category', 20)->index();
            $t->string('description');
            $t->unsignedSmallInteger('quantity')->default(1);
            $t->decimal('unit_price', 10, 2);
            $t->decimal('amount', 12, 2);        // before tax
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('tax_amount', 12, 2)->default(0);
            $t->decimal('total', 12, 2);
            $t->date('posted_on')->index();      // business date the charge belongs to
            $t->unsignedTinyInteger('split_no')->default(1); // which bill (split bills)
            $t->boolean('voided')->default(false);
            $t->string('void_reason')->nullable();
            $t->foreignId('posted_by')->nullable();
            $t->timestamps();
        });

        Schema::create('cash_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('user_id')->index();
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->decimal('opening_cash', 12, 2)->default(0);
            $t->decimal('expected_cash', 12, 2)->nullable();
            $t->decimal('counted_cash', 12, 2)->nullable();
            $t->decimal('difference', 12, 2)->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('night_audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->date('business_date');
            $t->foreignId('run_by')->nullable();
            $t->json('summary')->nullable();
            $t->boolean('locked')->default(true);
            $t->timestamps();
            $t->unique(['hotel_id', 'business_date']);
        });
    }

    public function down(): void
    {
        foreach (['night_audits', 'cash_shifts', 'folio_items'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
