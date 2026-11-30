<?php

namespace App\Services;

use App\Models\Addon;
use App\Models\Coupon;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class Pricing
{
    /** Pre-tax rate for one night of a room type, after seasons and the rate plan. */
    public static function nightlyRate(RoomType $type, CarbonInterface $date, ?RatePlan $plan = null, ?Collection $seasons = null): float
    {
        $rate = (float) $type->base_rate;

        $seasons ??= SeasonalRate::query()->where('active', true)
            ->where(fn ($q) => $q->whereNull('room_type_id')->orWhere('room_type_id', $type->id))
            ->get();

        $season = $seasons
            ->filter(function ($s) use ($type, $date) {
                if ($s->room_type_id && $s->room_type_id !== $type->id) {
                    return false;
                }
                if ($date->toDateString() < $s->start_date->toDateString() || $date->toDateString() > $s->end_date->toDateString()) {
                    return false;
                }
                if ($s->days_of_week) {
                    return in_array((string) $date->dayOfWeek, explode(',', $s->days_of_week), true);
                }

                return true;
            })
            ->sortByDesc(fn ($s) => [$s->room_type_id ? 1 : 0, $s->start_date->timestamp])
            ->first();

        if ($season) {
            $rate = $season->rate !== null
                ? (float) $season->rate
                : $rate * (1 + (float) $season->percent_change / 100);
        }

        if ($plan) {
            $rate = $plan->fixed_rate !== null
                ? (float) $plan->fixed_rate
                : $rate * (1 + (float) $plan->percent_change / 100);
        }

        return round($rate, 2);
    }

    /**
     * Full price of a stay. Money is pre-tax unless the key says total.
     *
     * @param  array<int,int>  $addonQuantities  addon id => quantity (0 = not taken)
     */
    public static function quote(RoomType $type, CarbonInterface $from, CarbonInterface $to, int $adults = 1, int $children = 0, array $addonQuantities = [], ?string $couponCode = null, ?RatePlan $plan = null, ?float $fixedTotal = null): array
    {
        $nights = Availability::nightsBetween($from, $to);
        $seasons = SeasonalRate::query()->where('active', true)
            ->where(fn ($q) => $q->whereNull('room_type_id')->orWhere('room_type_id', $type->id))
            ->get();

        $roomTotal = 0.0;
        $lines = [];
        $count = max(1, $nights->count());
        foreach ($nights as $i => $night) {
            $rate = self::nightlyRate($type, $night, $plan, $seasons);
            if ($fixedTotal !== null) { // a package: one price for the stay, shared over the nights to the paisa
                $rate = $i === $count - 1 ? round($fixedTotal - $roomTotal, 2) : round($fixedTotal / $count, 2);
            }
            $roomTotal += $rate;
            $lines[] = ['date' => $night->toDateString(), 'rate' => $rate];
        }
        $roomTotal = round($roomTotal, 2);

        // Coupon
        $discount = 0.0;
        $coupon = null;
        $couponError = null;
        if ($couponCode) {
            $coupon = Coupon::query()->where('active', true)->whereRaw('upper(code) = ?', [strtoupper(trim($couponCode))])->first();
            if (! $coupon) {
                $couponError = 'This coupon code is not valid.';
            } elseif ($coupon->valid_from && $from->toDateString() < $coupon->valid_from->toDateString()) {
                $couponError = 'This coupon is not valid for these dates yet.';
                $coupon = null;
            } elseif ($coupon->valid_to && $to->toDateString() > $coupon->valid_to->copy()->addDay()->toDateString()) {
                $couponError = 'This coupon has expired for these dates.';
                $coupon = null;
            } elseif ($coupon->usage_limit && $coupon->used >= $coupon->usage_limit) {
                $couponError = 'This coupon has been fully used.';
                $coupon = null;
            } elseif ($nights->count() < $coupon->min_nights) {
                $couponError = 'This coupon needs at least '.$coupon->min_nights.' nights.';
                $coupon = null;
            }
            if ($coupon) {
                $discount = $coupon->type === 'percent'
                    ? round($roomTotal * (float) $coupon->value / 100, 2)
                    : min($roomTotal, (float) $coupon->value);
            }
        }

        // Spread the discount over the nights, then work out GST per night on the rate actually charged.
        $roomTax = 0.0;
        $nightly = [];
        foreach ($lines as $line) {
            $share = $roomTotal > 0 ? $line['rate'] / $roomTotal : 0;
            $net = round($line['rate'] - $discount * $share, 2);
            $gstRate = Gst::roomRate($net, (float) $type->base_rate);
            $tax = Gst::tax($net, $gstRate);
            $roomTax += $tax;
            $nightly[] = $line + ['net' => $net, 'gst_rate' => $gstRate, 'tax' => $tax];
        }

        // Add-ons
        $addonLines = [];
        $addonsTotal = 0.0;
        $addonsTax = 0.0;
        $people = max(1, $adults + $children);
        foreach (Addon::query()->where('active', true)->whereIn('id', array_keys(array_filter($addonQuantities)))->get() as $addon) {
            $qty = max(1, (int) ($addonQuantities[$addon->id] ?? 1));
            $multiplier = match ($addon->charge_type) {
                'per_night' => $nights->count(),
                'per_person' => $people,
                default => 1,
            };
            $total = round((float) $addon->price * $qty * $multiplier, 2);
            $tax = Gst::tax($total, (float) $addon->gst_rate);
            $addonLines[] = [
                'addon_id' => $addon->id, 'name' => $addon->name, 'quantity' => $qty * $multiplier,
                'unit_price' => (float) $addon->price, 'total' => $total, 'gst_rate' => (float) $addon->gst_rate, 'tax' => $tax,
            ];
            $addonsTotal += $total;
            $addonsTax += $tax;
        }

        $net = $roomTotal - $discount;
        $taxTotal = round($roomTax + $addonsTax, 2);

        return [
            'nights' => $nights->count(),
            'nightly' => $nightly,
            'room_total' => $roomTotal,
            'discount' => $discount,
            'coupon' => $coupon,
            'coupon_error' => $couponError,
            'addons' => $addonLines,
            'addons_total' => round($addonsTotal, 2),
            'tax_total' => $taxTotal,
            'taxable_total' => round($net + $addonsTotal, 2),
            'grand_total' => round($net + $addonsTotal + $taxTotal, 2),
        ];
    }
}
