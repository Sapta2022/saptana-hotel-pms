<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $t) {
            $t->string('description')->nullable();
            $t->string('payment_ref')->nullable();
        });
        Schema::table('hotel_subscriptions', function (Blueprint $t) {
            $t->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hotel_subscriptions', fn (Blueprint $t) => $t->dropColumn('notes'));
        Schema::table('subscription_invoices', fn (Blueprint $t) => $t->dropColumn(['description', 'payment_ref']));
    }
};
