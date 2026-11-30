<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $t) {
            $t->decimal('latitude', 10, 7)->nullable();       // where staff clock in from
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedInteger('attendance_radius_m')->default(150);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('designation', 60)->nullable();
            $t->decimal('monthly_salary', 10, 2)->nullable();
            $t->date('joined_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hotels', fn (Blueprint $t) => $t->dropColumn(['latitude', 'longitude', 'attendance_radius_m']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['designation', 'monthly_salary', 'joined_on']));
    }
};
