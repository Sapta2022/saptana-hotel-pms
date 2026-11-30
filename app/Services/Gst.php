<?php

namespace App\Services;

use Carbon\CarbonInterface;

/**
 * GST helpers for Indian hotels. Rates come from config/hotel.php so a CA can change them
 * without touching code. Room GST depends on the nightly rate, not on the length of stay.
 */
class Gst
{
    /** GST % for one room night. $declared is the room type's base rate (used when basis = declared). */
    public static function roomRate(float $nightlyInvoiced, ?float $declared = null): float
    {
        $basis = config('hotel.gst_slab_basis', 'invoiced') === 'declared' && $declared !== null
            ? $declared
            : $nightlyInvoiced;

        foreach (config('hotel.gst_room_slabs') as $slab) {
            if ($slab['upto'] === null || $basis <= $slab['upto']) {
                return (float) $slab['rate'];
            }
        }

        return 18.0;
    }

    public static function foodRate(): float
    {
        return (float) config('hotel.gst_food_rate', 5);
    }

    public static function serviceRate(): float
    {
        return (float) config('hotel.gst_service_rate', 18);
    }

    public static function tax(float $amount, float $rate): float
    {
        return round($amount * $rate / 100, 2);
    }

    /** Financial year label such as 2026-27 (April to March). */
    public static function finYear(CarbonInterface $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return $start.'-'.substr((string) ($start + 1), 2);
    }

    /** Split tax into CGST and SGST halves (intra-state supply). */
    public static function halves(float $tax): array
    {
        $half = round($tax / 2, 2);

        return [$half, round($tax - $half, 2)];
    }
}
