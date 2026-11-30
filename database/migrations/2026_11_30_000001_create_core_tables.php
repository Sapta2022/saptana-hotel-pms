<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotels', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('domain')->nullable()->unique();
            $t->string('tagline')->nullable();
            $t->text('about')->nullable();
            $t->string('address')->nullable();
            $t->string('city')->nullable();
            $t->string('state')->nullable();
            $t->string('phone')->nullable();
            $t->string('whatsapp')->nullable();
            $t->string('email')->nullable();
            $t->string('gstin')->nullable();
            $t->string('logo_path')->nullable();
            $t->string('checkin_time', 5)->default('12:00');
            $t->string('checkout_time', 5)->default('11:00');
            $t->string('currency', 3)->default('INR');
            $t->text('cancellation_policy')->nullable();
            $t->unsignedTinyInteger('free_cancel_days')->default(2);
            $t->unsignedTinyInteger('advance_percent')->default(25);
            $t->boolean('active')->default(true);
            $t->json('settings')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->nullable()->index();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('staff')->index();
            $t->boolean('active')->default(true);
            $t->string('locale', 5)->default('en');
            $t->timestamp('last_login_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        // Owners and chain managers can work in several hotels.
        Schema::create('hotel_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('user_id')->index();
            $t->unique(['hotel_id', 'user_id']);
        });

        Schema::create('room_types', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->string('slug');
            $t->text('description')->nullable();
            $t->decimal('base_rate', 10, 2);
            $t->unsignedTinyInteger('max_adults')->default(2);
            $t->unsignedTinyInteger('max_children')->default(1);
            $t->json('amenities')->nullable();
            $t->string('photo')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['hotel_id', 'slug']);
        });

        Schema::create('rooms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_type_id')->index();
            $t->string('number', 20);
            $t->string('floor', 20)->nullable();
            // clean, dirty, inspected, out_of_order
            $t->string('status', 20)->default('clean')->index();
            $t->json('features')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['hotel_id', 'number']);
        });

        Schema::create('seasonal_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_type_id')->nullable()->index();
            $t->string('name');
            $t->date('start_date');
            $t->date('end_date');
            $t->decimal('rate', 10, 2)->nullable();      // fixed nightly rate, or
            $t->decimal('percent_change', 6, 2)->nullable(); // +20 or -10 percent on the base rate
            $t->string('days_of_week')->nullable();       // e.g. "5,6" for Fri and Sat; empty = all days
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('addons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->decimal('price', 10, 2);
            $t->string('charge_type', 20)->default('per_stay'); // per_stay, per_night, per_person
            $t->decimal('gst_rate', 5, 2)->default(5);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('code', 40);
            $t->string('type', 10)->default('percent'); // percent, fixed
            $t->decimal('value', 10, 2);
            $t->unsignedSmallInteger('min_nights')->default(1);
            $t->date('valid_from')->nullable();
            $t->date('valid_to')->nullable();
            $t->unsignedInteger('usage_limit')->nullable();
            $t->unsignedInteger('used')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['hotel_id', 'code']);
        });

        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('badge')->nullable();
            $t->string('coupon_code')->nullable();
            $t->date('valid_to')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('blocked_dates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_type_id')->nullable()->index();
            $t->foreignId('room_id')->nullable()->index();
            $t->date('start_date');
            $t->date('end_date'); // last blocked night, inclusive
            $t->string('reason')->nullable();
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->string('type', 20)->default('corporate'); // corporate, agent
            $t->string('gstin')->nullable();
            $t->string('contact_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->decimal('credit_limit', 12, 2)->default(0);
            $t->decimal('commission_percent', 5, 2)->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('guests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->string('phone', 30)->nullable()->index();
            $t->string('email')->nullable()->index();
            $t->string('address')->nullable();
            $t->string('city')->nullable();
            $t->string('nationality', 60)->default('Indian');
            $t->boolean('is_foreign')->default(false);
            $t->string('id_type', 30)->nullable();
            $t->string('id_number', 60)->nullable();
            $t->string('id_photo_path')->nullable();
            $t->string('passport_no', 30)->nullable();
            $t->string('visa_no', 30)->nullable();
            $t->date('visa_expiry')->nullable();
            $t->string('visa_photo_path')->nullable();
            $t->string('guest_photo_path')->nullable();
            $t->boolean('vip')->default(false);
            $t->text('notes')->nullable();
            $t->unsignedInteger('stays_count')->default(0);
            $t->timestamps();
        });

        Schema::create('reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('reference', 20)->unique();
            $t->foreignId('guest_id')->nullable()->index();
            $t->foreignId('room_type_id')->index();
            $t->foreignId('room_id')->nullable()->index();
            $t->foreignId('company_id')->nullable()->index();
            $t->foreignId('rate_plan_id')->nullable()->index();
            $t->foreignId('group_block_id')->nullable()->index();
            $t->date('check_in')->index();
            $t->date('check_out')->index();
            $t->unsignedTinyInteger('adults')->default(1);
            $t->unsignedTinyInteger('children')->default(0);
            // pending, confirmed, checked_in, checked_out, cancelled, no_show
            $t->string('status', 20)->default('confirmed')->index();
            // direct, walk_in, phone, ota, corporate
            $t->string('source', 20)->default('direct');
            $t->string('ota_name')->nullable();
            $t->string('ota_reference')->nullable();
            $t->decimal('room_total', 12, 2)->default(0);
            $t->decimal('addons_total', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->string('coupon_code', 40)->nullable();
            $t->decimal('total_amount', 12, 2)->default(0);
            $t->decimal('advance_required', 12, 2)->default(0);
            $t->string('payment_mode', 20)->default('pay_at_hotel'); // pay_at_hotel, online, advance_online
            $t->string('meal_plan', 20)->nullable();
            $t->text('special_requests')->nullable();
            $t->text('notes')->nullable();
            $t->json('nightly_rates')->nullable();
            $t->timestamp('checked_in_at')->nullable();
            $t->timestamp('checked_out_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('reservation_addons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reservation_id')->index();
            $t->foreignId('addon_id')->nullable();
            $t->string('name');
            $t->unsignedSmallInteger('quantity')->default(1);
            $t->decimal('unit_price', 10, 2);
            $t->decimal('total', 10, 2);
            $t->decimal('gst_rate', 5, 2)->default(5);
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->nullable()->index();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('action', 60)->index();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('summary')->nullable();
            $t->json('meta')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        // In-app alerts for staff (the same rows are sent as push when push keys exist).
        Schema::create('staff_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('role', 30)->nullable();
            $t->string('title');
            $t->string('body')->nullable();
            $t->string('url')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index();
            $t->string('endpoint', 500);
            $t->string('p256dh')->nullable();
            $t->string('auth')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['push_subscriptions', 'staff_notifications', 'activity_logs', 'reservation_addons', 'reservations',
            'guests', 'companies', 'blocked_dates', 'offers', 'coupons', 'addons', 'seasonal_rates', 'rooms',
            'room_types', 'hotel_user', 'users', 'hotels'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
