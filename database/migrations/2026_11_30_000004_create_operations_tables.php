<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 5: housekeeping and maintenance
        Schema::create('checklist_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_type_id')->nullable();
            $t->string('name');
            $t->string('task_type', 20)->default('cleaning');
            $t->json('items'); // ["Change linen", "Clean bathroom", ...]
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('housekeeping_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_id')->index();
            $t->foreignId('reservation_id')->nullable()->index();
            $t->foreignId('assigned_to')->nullable()->index();
            $t->string('type', 20)->default('cleaning'); // cleaning, turndown, inspection, deep_clean
            $t->string('status', 20)->default('pending')->index(); // pending, in_progress, done, skipped
            $t->string('priority', 10)->default('normal');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->json('checklist')->nullable(); // [{text, done}]
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('maintenance_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_id')->nullable()->index();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('area', 60)->nullable();
            $t->string('priority', 10)->default('normal'); // low, normal, high, urgent
            $t->string('status', 20)->default('open')->index(); // open, in_progress, resolved
            $t->boolean('blocks_room')->default(false);
            $t->string('photo_path')->nullable();
            $t->foreignId('reported_by')->nullable();
            $t->foreignId('assigned_to')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->text('resolution')->nullable();
            $t->timestamps();
        });

        Schema::create('lost_found_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_id')->nullable();
            $t->string('item');
            $t->text('description')->nullable();
            $t->date('found_on');
            $t->string('found_by')->nullable();
            $t->string('status', 20)->default('stored'); // stored, returned, disposed
            $t->string('claimed_by')->nullable();
            $t->date('returned_on')->nullable();
            $t->timestamps();
        });

        // Phase 6: restaurant, room service and other charges
        Schema::create('menu_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('menu_category_id')->index();
            $t->string('name');
            $t->decimal('price', 10, 2);
            $t->decimal('gst_rate', 5, 2)->default(5);
            $t->boolean('veg')->default(true);
            $t->boolean('available')->default(true);
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('number', 20);
            $t->string('type', 12)->default('dine_in'); // dine_in, room_service, takeaway
            $t->string('table_label', 20)->nullable();
            $t->foreignId('room_id')->nullable();
            $t->foreignId('reservation_id')->nullable()->index();
            // open, sent, ready, served, billed, cancelled
            $t->string('status', 12)->default('open')->index();
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('tax_total', 12, 2)->default(0);
            $t->decimal('total', 12, 2)->default(0);
            $t->string('payment_method', 20)->nullable(); // set when settled at the table instead of the room
            $t->timestamp('billed_at')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->index();
            $t->foreignId('menu_item_id')->nullable();
            $t->string('name');
            $t->unsignedSmallInteger('quantity')->default(1);
            $t->decimal('unit_price', 10, 2);
            $t->decimal('gst_rate', 5, 2)->default(5);
            $t->decimal('total', 12, 2);
            $t->string('note')->nullable();
        });

        // Minibar, laundry, spa and other quick-post prices.
        Schema::create('service_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('category', 20); // minibar, laundry, spa, transport, other
            $t->string('name');
            $t->decimal('price', 10, 2);
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        // Phase 7: staff and HR
        Schema::create('attendance_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('user_id')->index();
            $t->date('work_date')->index();
            $t->timestamp('clock_in')->nullable();
            $t->timestamp('clock_out')->nullable();
            $t->decimal('in_lat', 10, 7)->nullable();
            $t->decimal('in_lng', 10, 7)->nullable();
            $t->decimal('out_lat', 10, 7)->nullable();
            $t->decimal('out_lng', 10, 7)->nullable();
            $t->unsignedInteger('in_distance_m')->nullable();
            $t->boolean('in_on_site')->nullable();
            $t->boolean('out_on_site')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('roster_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('user_id')->index();
            $t->date('shift_date')->index();
            $t->string('shift', 20); // morning, evening, night, off
            $t->string('starts_at', 5)->nullable();
            $t->string('ends_at', 5)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'shift_date']);
        });

        Schema::create('leave_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('user_id')->index();
            $t->date('from_date');
            $t->date('to_date');
            $t->string('type', 20)->default('casual'); // casual, sick, earned, unpaid
            $t->text('reason')->nullable();
            $t->string('status', 12)->default('pending'); // pending, approved, rejected
            $t->foreignId('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['leave_requests', 'roster_shifts', 'attendance_records', 'service_items', 'order_items', 'orders',
            'menu_items', 'menu_categories', 'lost_found_items', 'maintenance_tickets', 'housekeeping_tasks',
            'checklist_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
