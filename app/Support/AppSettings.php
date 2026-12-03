<?php

namespace App\Support;

use App\Models\Hotel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Install-wide settings kept in the app_settings table. They apply to every hotel in this install. */
class AppSettings
{
    public static function get(string $key, ?string $default = null): ?string
    {
        if (! Schema::hasTable('app_settings')) {
            return $default;
        }

        return DB::table('app_settings')->where('key', $key)->value('value') ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        DB::table('app_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** True when the owner turned on "multiple hotels", or when this install already has more than one hotel. */
    public static function multiHotel(): bool
    {
        return self::get('multi_hotel') === '1' || Hotel::query()->count() > 1;
    }

    /** True only when the owner chose to sell this system by subscription (plans, per-hotel limits, billing). Off by default: every feature is on. */
    public static function sellPlans(): bool
    {
        return self::get('sell_plans') === '1';
    }
}
