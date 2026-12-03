<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Departments: every hotel has its own, each can have any number of users.
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->string('profile', 30); // which access profile (role) its users get
            $t->string('description')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['hotel_id', 'name']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('department_id')->nullable()->index();
            $t->boolean('is_head')->default(false);
        });

        // Laundry
        Schema::create('laundry_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('number', 20);
            $t->unsignedInteger('seq')->default(0);
            $t->string('kind', 12)->default('guest'); // guest (in-house), walk_in (outside customer), hotel (own linen)
            $t->foreignId('reservation_id')->nullable()->index();
            $t->foreignId('room_id')->nullable();
            $t->string('customer_name')->nullable();
            $t->string('customer_phone', 30)->nullable();
            $t->string('service', 10)->default('regular'); // regular, express
            $t->string('status', 12)->default('received')->index(); // received, washing, ready, delivered, cancelled
            $t->timestamp('due_at')->nullable();
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('tax_total', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->string('payment_method', 12)->nullable();
            $t->boolean('charged')->default(false); // posted to the room bill or paid
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->foreignId('assigned_to')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
        });
        Schema::create('laundry_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('laundry_order_id')->index();
            $t->string('name');
            $t->unsignedInteger('quantity')->default(1);
            $t->decimal('unit_price', 10, 2)->default(0);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->decimal('total', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::table('payments', fn (Blueprint $t) => $t->foreignId('laundry_order_id')->nullable()->index());

        // Store, purchase and requisitions
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->string('contact_name')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('gstin', 20)->nullable();
            $t->string('address')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('stock_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->string('sku', 40)->nullable();
            $t->string('category', 30)->default('general'); // housekeeping, kitchen, laundry, maintenance, general
            $t->string('unit', 15)->default('pcs');
            $t->decimal('qty', 12, 2)->default(0);
            $t->decimal('min_level', 12, 2)->default(0);
            $t->decimal('last_cost', 12, 2)->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('stock_item_id')->index();
            $t->string('type', 10); // in, out, adjust
            $t->decimal('qty', 12, 2); // signed: plus adds stock, minus removes it
            $t->decimal('balance_after', 12, 2)->default(0);
            $t->decimal('unit_cost', 12, 2)->nullable();
            $t->foreignId('department_id')->nullable();
            $t->foreignId('supplier_id')->nullable();
            $t->string('reference', 40)->nullable();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('number', 20);
            $t->unsignedInteger('seq')->default(0);
            $t->foreignId('supplier_id')->index();
            $t->string('status', 12)->default('ordered')->index(); // ordered, received, cancelled
            $t->date('order_date');
            $t->date('expected_on')->nullable();
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('tax_total', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->index();
            $t->foreignId('stock_item_id')->index();
            $t->string('name');
            $t->decimal('quantity', 12, 2);
            $t->decimal('unit_cost', 12, 2);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->decimal('total', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('stock_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('stock_item_id')->index();
            $t->foreignId('department_id')->nullable()->index();
            $t->decimal('quantity', 12, 2);
            $t->string('status', 12)->default('requested')->index(); // requested, issued, rejected
            $t->string('note')->nullable();
            $t->foreignId('requested_by')->nullable();
            $t->foreignId('handled_by')->nullable();
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
        });

        // Expenses (petty cash and vendor bills)
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->date('spent_on');
            $t->string('category', 30);
            $t->decimal('amount', 12, 2);
            $t->string('paid_to')->nullable();
            $t->string('method', 12)->default('cash');
            $t->foreignId('department_id')->nullable();
            $t->string('reference', 40)->nullable();
            $t->string('notes')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });

        // Existing hotels get the standard departments and their current staff are placed in them.
        foreach (DB::table('hotels')->pluck('id') as $hotelId) {
            \App\Support\Departments::seedRaw((int) $hotelId);
        }
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('laundry_order_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['department_id', 'is_head']));
        foreach (['expenses', 'stock_requests', 'purchase_order_lines', 'purchase_orders', 'stock_movements', 'stock_items', 'suppliers', 'laundry_order_items', 'laundry_orders', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
