<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('housekeeping_tasks', function (Blueprint $t) {
            $t->string('source', 20)->nullable(); // checkout, room_change, stayover, repair, inspection, manual
        });
        Schema::table('maintenance_tickets', function (Blueprint $t) {
            $t->string('prev_room_status', 20)->nullable(); // restored (as dirty) when the ticket is resolved
        });
    }

    public function down(): void
    {
        Schema::table('housekeeping_tasks', fn (Blueprint $t) => $t->dropColumn('source'));
        Schema::table('maintenance_tickets', fn (Blueprint $t) => $t->dropColumn('prev_room_status'));
    }
};
