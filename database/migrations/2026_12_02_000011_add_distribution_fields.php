<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $t) {
            $t->foreignId('package_id')->nullable()->after('rate_plan_id');
        });
        Schema::table('room_types', function (Blueprint $t) {
            $t->string('channel_code', 40)->nullable(); // the room code the channel manager uses for this type
        });
        Schema::table('channel_connections', function (Blueprint $t) {
            $t->string('webhook_token', 40)->nullable()->unique();
            $t->boolean('auto_push')->default(true);
        });
        Schema::table('channel_sync_logs', function (Blueprint $t) {
            $t->unsignedInteger('items')->default(0); // room-nights or bookings handled
        });
    }

    public function down(): void
    {
        Schema::table('channel_sync_logs', fn (Blueprint $t) => $t->dropColumn('items'));
        Schema::table('channel_connections', function (Blueprint $t) {
            $t->dropColumn(['webhook_token', 'auto_push']);
        });
        Schema::table('room_types', fn (Blueprint $t) => $t->dropColumn('channel_code'));
        Schema::table('reservations', fn (Blueprint $t) => $t->dropColumn('package_id'));
    }
};
