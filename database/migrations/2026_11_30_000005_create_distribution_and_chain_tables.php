<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 8: rates and distribution
        Schema::create('rate_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->string('code', 20);
            // member, corporate, non_refundable, standard, package
            $t->string('kind', 20)->default('standard');
            $t->string('meal_plan', 20)->nullable(); // EP, CP, MAP, AP
            $t->decimal('percent_change', 6, 2)->default(0); // vs the nightly rate, e.g. -10
            $t->decimal('fixed_rate', 10, 2)->nullable();
            $t->boolean('refundable')->default(true);
            $t->unsignedSmallInteger('min_nights')->default(1);
            $t->foreignId('company_id')->nullable();
            $t->boolean('public')->default(true); // shown on the booking site
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['hotel_id', 'code']);
        });

        Schema::create('packages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->text('description')->nullable();
            $t->foreignId('room_type_id')->nullable();
            $t->unsignedSmallInteger('nights')->default(2);
            $t->decimal('price', 10, 2);
            $t->json('inclusions')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('group_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('name');
            $t->foreignId('company_id')->nullable();
            $t->foreignId('room_type_id')->index();
            $t->unsignedSmallInteger('rooms');
            $t->date('start_date');
            $t->date('end_date');
            $t->date('release_date')->nullable(); // unused rooms go back on sale on this date
            $t->decimal('rate', 10, 2)->nullable();
            $t->string('status', 12)->default('held'); // held, released, converted
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('ical_feeds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('room_type_id')->index();
            $t->string('channel_name'); // MakeMyTrip, Booking.com, Airbnb ...
            $t->string('import_url', 500)->nullable();
            $t->string('export_token', 40)->unique();
            $t->timestamp('last_synced_at')->nullable();
            $t->string('last_status')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('channel_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('provider', 30);      // channex, siteminder, ezee ...
            $t->string('property_id')->nullable();
            $t->text('credentials')->nullable(); // encrypted JSON
            $t->string('status', 20)->default('not_connected');
            $t->timestamp('last_push_at')->nullable();
            $t->timestamps();
        });

        Schema::create('channel_sync_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('direction', 8); // push, pull
            $t->string('action', 40);
            $t->string('status', 12);   // ok, skipped, failed
            $t->text('detail')->nullable();
            $t->timestamps();
        });

        // Phase 9: chain and SaaS
        Schema::create('subscription_plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 20)->unique();
            $t->decimal('monthly_price', 10, 2);
            $t->unsignedSmallInteger('max_rooms')->nullable();
            $t->json('modules')->nullable(); // list of enabled module keys
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('hotel_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('subscription_plan_id');
            $t->date('starts_on');
            $t->date('renews_on')->nullable();
            $t->unsignedTinyInteger('contract_months')->default(9);
            $t->unsignedTinyInteger('advance_months')->default(3);
            $t->string('status', 12)->default('active'); // trial, active, paused, ended
            $t->json('extra_modules')->nullable();
            $t->decimal('custom_price', 10, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('subscription_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('number', 30)->unique();
            $t->date('period_from');
            $t->date('period_to');
            $t->decimal('amount', 12, 2);
            $t->decimal('gst', 12, 2)->default(0);
            $t->string('status', 12)->default('due'); // due, paid
            $t->date('paid_on')->nullable();
            $t->timestamps();
        });

        Schema::create('onboarding_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->string('title');
            $t->string('key', 40);
            $t->boolean('done')->default(false);
            $t->timestamp('done_at')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['onboarding_tasks', 'subscription_invoices', 'hotel_subscriptions', 'subscription_plans',
            'channel_sync_logs', 'channel_connections', 'ical_feeds', 'group_blocks', 'packages', 'rate_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
