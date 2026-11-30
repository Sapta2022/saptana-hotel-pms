<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $t) {
            $t->date('date_of_birth')->nullable();
            $t->date('passport_expiry')->nullable();
            $t->string('visa_type', 40)->nullable();
            $t->date('arrived_india_on')->nullable();   // Form C: date of arrival in India
            $t->string('arrived_from')->nullable();     // Form C: coming from
            $t->string('next_destination')->nullable(); // Form C: next destination
            $t->string('purpose_of_visit', 60)->nullable();
            $t->boolean('blacklisted')->default(false);
            $t->string('blacklist_reason')->nullable();
        });

        Schema::table('reservations', function (Blueprint $t) {
            $t->string('form_c_status', 12)->nullable()->index(); // pending, filed
            $t->timestamp('form_c_due_at')->nullable();
            $t->timestamp('form_c_filed_at')->nullable();
            $t->string('form_c_reference')->nullable();
        });

        // Other people staying on the same booking (each can have their own ID and Form C).
        Schema::create('stay_guests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->index();
            $t->foreignId('reservation_id')->index();
            $t->foreignId('guest_id')->index();
            $t->timestamps();
            $t->unique(['reservation_id', 'guest_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_guests');
        Schema::table('reservations', fn (Blueprint $t) => $t->dropColumn(['form_c_status', 'form_c_due_at', 'form_c_filed_at', 'form_c_reference']));
        Schema::table('guests', fn (Blueprint $t) => $t->dropColumn(['date_of_birth', 'passport_expiry', 'visa_type', 'arrived_india_on', 'arrived_from', 'next_destination', 'purpose_of_visit', 'blacklisted', 'blacklist_reason']));
    }
};
