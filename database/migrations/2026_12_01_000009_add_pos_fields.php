<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedInteger('seq')->default(0);     // running bill number per hotel
            $t->string('cancel_reason')->nullable();
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->timestamp('sent_at')->nullable();       // set when the item went to the kitchen on a KOT
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('order_id')->nullable()->index(); // restaurant bill settled at the table
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['seq', 'cancel_reason']));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('sent_at'));
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('order_id'));
    }
};
