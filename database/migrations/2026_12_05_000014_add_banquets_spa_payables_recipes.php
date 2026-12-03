<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Banquets and events
        Schema::create('banquet_halls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name', 80);
            $t->unsignedInteger('capacity')->default(0);
            $t->decimal('rent', 12, 2)->default(0);       // usual hall rent for one event
            $t->text('notes')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('banquet_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('number', 20);
            $t->unsignedInteger('seq')->default(0);
            $t->foreignId('hall_id')->nullable()->index();
            $t->string('type', 20)->default('wedding');
            $t->string('status', 12)->default('enquiry')->index(); // enquiry, tentative, confirmed, completed, cancelled
            $t->string('client_name', 120);
            $t->string('client_phone', 30)->nullable();
            $t->string('client_email', 120)->nullable();
            $t->string('client_gstin', 20)->nullable();
            $t->string('client_address', 200)->nullable();
            $t->date('event_date')->index();
            $t->string('start_time', 5)->default('18:00');
            $t->string('end_time', 5)->default('23:00');
            $t->unsignedInteger('guests')->default(0);
            $t->decimal('hall_rent', 12, 2)->default(0);
            $t->decimal('plate_rate', 12, 2)->default(0);
            $t->decimal('hall_gst', 5, 2)->default(18);
            $t->decimal('food_gst', 5, 2)->default(18);
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('tax_total', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->string('invoice_no', 30)->nullable();
            $t->date('invoiced_on')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('banquet_event_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('banquet_event_id')->index();
            $t->string('description', 160);
            $t->decimal('quantity', 10, 2)->default(1);
            $t->decimal('unit_price', 12, 2)->default(0);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->decimal('total', 12, 2)->default(0);
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('banquet_event_id')->nullable()->index();
            $t->foreignId('spa_booking_id')->nullable()->index();
        });

        // Spa and wellness
        Schema::create('spa_treatments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name', 80);
            $t->unsignedInteger('duration_min')->default(60);
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('spa_bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('number', 20);
            $t->unsignedInteger('seq')->default(0);
            $t->foreignId('treatment_id')->index();
            $t->foreignId('therapist_id')->nullable()->index();
            $t->string('kind', 10)->default('guest'); // guest (in-house) or walk_in
            $t->foreignId('reservation_id')->nullable()->index();
            $t->foreignId('room_id')->nullable();
            $t->string('customer_name', 120)->nullable();
            $t->string('customer_phone', 30)->nullable();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at');
            $t->string('status', 12)->default('booked')->index(); // booked, in_progress, completed, cancelled, no_show
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('tax_total', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->boolean('charged')->default(false);
            $t->string('payment_method', 10)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });

        // Vendor bills, payments and the supplier ledger
        Schema::table('suppliers', function (Blueprint $t) {
            $t->unsignedInteger('credit_days')->default(0);
            $t->decimal('opening_balance', 12, 2)->default(0); // owed to the supplier when this system started
        });

        Schema::create('supplier_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('supplier_id')->index();
            $t->foreignId('purchase_order_id')->nullable()->index();
            $t->string('bill_no', 40);
            $t->date('bill_date');
            $t->date('due_date');
            $t->decimal('amount', 12, 2);
            $t->text('notes')->nullable();
            $t->boolean('cancelled')->default(false);
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('supplier_id')->index();
            $t->foreignId('supplier_bill_id')->nullable()->index(); // null = on account / advance
            $t->decimal('amount', 12, 2);
            $t->string('method', 10)->default('bank');
            $t->date('paid_on');
            $t->string('reference', 60)->nullable();
            $t->string('note', 200)->nullable();
            $t->foreignId('expense_id')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });

        // Recipes and food cost
        Schema::create('recipes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('menu_item_id')->index();
            $t->decimal('portions', 8, 2)->default(1); // how many portions the lines below make
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['hotel_id', 'menu_item_id']);
        });

        Schema::create('recipe_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recipe_id')->index();
            $t->foreignId('stock_item_id')->index();
            $t->decimal('quantity', 12, 3);          // for the whole recipe (all portions)
            $t->decimal('waste_percent', 5, 2)->default(0);
        });

        // Two more departments for every existing hotel (new hotels get them from Departments::DEFAULTS).
        foreach (\Illuminate\Support\Facades\DB::table('hotels')->pluck('id') as $hotelId) {
            \App\Support\Departments::seedRaw((int) $hotelId);
        }
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn(['banquet_event_id', 'spa_booking_id']));
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn(['credit_days', 'opening_balance']));
        foreach (['recipe_lines', 'recipes', 'supplier_payments', 'supplier_bills', 'spa_bookings', 'spa_treatments', 'banquet_event_lines', 'banquet_events', 'banquet_halls'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
