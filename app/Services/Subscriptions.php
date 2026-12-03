<?php

namespace App\Services;

use App\Models\HotelSubscription;
use App\Models\Room;
use App\Models\SubscriptionInvoice;
use App\Support\Tenant;
use Carbon\Carbon;
use RuntimeException;

/**
 * Selling the system to hotels (SaaS): plans, a subscription per hotel, advance invoices, and plan limits.
 * This is bookkeeping only. Payment is taken outside the system (bank transfer, UPI) and marked paid by the owner.
 *
 * A hotel with no subscription row has no limits (the demo hotel and a hotel you run yourself).
 * Modules a plan can switch off are listed in OPTIONAL; the rest is always on so a hotel never loses its guest data.
 */
class Subscriptions
{
    public const OPTIONAL = ['audit', 'reports', 'housekeeping', 'maintenance', 'services', 'pos', 'rates', 'distribution', 'messages', 'payroll', 'hr', 'laundry', 'inventory', 'purchase', 'requisitions', 'expenses', 'banquet', 'spa', 'payables', 'recipes'];

    /** Route name prefix => module, used to block a page whose module the plan does not include. */
    public const ROUTE_MODULES = [
        'admin.pos.' => 'pos', 'admin.services.' => 'services', 'admin.housekeeping.' => 'housekeeping', 'admin.lostfound.' => 'housekeeping',
        'admin.maintenance.' => 'maintenance', 'admin.hr.' => 'hr', 'admin.me.' => 'hr', 'admin.payroll.' => 'payroll', 'admin.rates.' => 'rates',
        'admin.groups.' => 'rates', 'admin.channels.' => 'distribution', 'admin.messages.' => 'messages', 'admin.audit.' => 'audit', 'admin.reports.' => 'reports', 'admin.tally.' => 'reports',
        'admin.laundry.' => 'laundry', 'admin.stock.' => 'inventory', 'admin.purchase.' => 'purchase', 'admin.requests.' => 'requisitions', 'admin.expenses.' => 'expenses',
        'admin.banquet.' => 'banquet', 'admin.spa.' => 'spa', 'admin.payables.' => 'payables', 'admin.recipes.' => 'recipes',
    ];

    public static function current(?int $hotelId = null): ?HotelSubscription
    {
        if (! \App\Support\AppSettings::sellPlans()) {
            return null; // not selling by subscription: no plan, no limits, everything on
        }
        $hotelId ??= Tenant::id();

        return $hotelId ? HotelSubscription::query()->with('plan')->where('hotel_id', $hotelId)->latest('id')->first() : null;
    }

    /** Modules this hotel may use, or null when everything is allowed. */
    public static function modules(?int $hotelId = null): ?array
    {
        $s = self::current($hotelId);
        if (! $s) {
            return null;
        }
        if (in_array($s->status, ['paused', 'ended'], true)) {
            return []; // core screens only
        }
        $mods = $s->plan?->modules;
        if (empty($mods)) {
            return null; // a plan with no list includes everything
        }

        return array_values(array_unique(array_merge($mods, $s->extra_modules ?? [])));
    }

    public static function moduleEnabled(?int $hotelId, string $module): bool
    {
        if (! in_array($module, self::OPTIONAL, true)) {
            return true;
        }
        $m = self::modules($hotelId);

        return $m === null || in_array($module, $m, true);
    }

    public static function moduleForRoute(?string $name): ?string
    {
        foreach (self::ROUTE_MODULES as $prefix => $module) {
            if ($name && str_starts_with($name, $prefix)) {
                return $module;
            }
        }

        return null;
    }

    /** A sentence for the banner when the hotel's subscription needs attention, else null. */
    public static function notice(): ?string
    {
        $s = self::current();
        if (! $s) {
            return null;
        }
        if (in_array($s->status, ['paused', 'ended'], true)) {
            return 'Your subscription is '.$s->status.'. Only the core screens (bookings, room chart, guests, billing, setup) are available until it is renewed.';
        }
        $overdue = SubscriptionInvoice::query()->where('hotel_id', $s->hotel_id)->where('status', 'due')->where('period_from', '<=', today()->subDays(7)->toDateString())->orderBy('period_from')->first();
        if ($overdue) {
            return 'Subscription invoice '.$overdue->number.' is overdue. Please pay it to avoid interruption.';
        }
        if ($s->status === 'trial' && $s->renews_on && $s->renews_on->lt(today())) {
            return 'Your trial has ended. Please choose a plan.';
        }

        return null;
    }

    public static function roomLimitMessage(): ?string
    {
        $max = self::current()?->plan?->max_rooms;
        if ($max && Room::query()->where('active', true)->count() >= $max) {
            return 'Your plan allows '.$max.' rooms. Upgrade the plan to add more.';
        }

        return null;
    }

    public static function price(HotelSubscription $s): float
    {
        return (float) ($s->custom_price ?? $s->plan?->monthly_price ?? 0);
    }

    /** Raise the next advance invoice: price x months, plus GST. Period starts where the last invoice ended. */
    public static function invoice(HotelSubscription $s, ?int $months = null): SubscriptionInvoice
    {
        if (! $s->plan) {
            throw new RuntimeException('Choose a plan first.');
        }
        $months = $months ?: (int) $s->advance_months ?: 1;
        $last = SubscriptionInvoice::query()->where('hotel_id', $s->hotel_id)->orderByDesc('period_to')->first();
        $from = $last ? Carbon::parse($last->period_to)->addDay() : Carbon::parse($s->starts_on);
        $to = $from->copy()->addMonthsNoOverflow($months)->subDay();
        $amount = round(self::price($s) * $months, 2);
        $gst = round($amount * (float) config('hotel.saas_gst', 18) / 100, 2);

        return SubscriptionInvoice::create([
            'hotel_id' => $s->hotel_id, 'number' => self::nextNumber(), 'period_from' => $from->toDateString(), 'period_to' => $to->toDateString(),
            'amount' => $amount, 'gst' => $gst, 'status' => 'due',
            'description' => $s->plan->name.' plan, '.$months.' month'.($months > 1 ? 's' : '').' ('.$from->format('d M Y').' to '.$to->format('d M Y').')',
        ]);
    }

    public static function nextNumber(): string
    {
        $prefix = 'SUB-'.now()->format('Y').'-';
        $n = (int) SubscriptionInvoice::query()->where('number', 'like', $prefix.'%')->count() + 1;
        while (SubscriptionInvoice::query()->where('number', $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public static function markPaid(SubscriptionInvoice $inv, ?string $on = null, ?string $ref = null): SubscriptionInvoice
    {
        if ($inv->status === 'paid') {
            throw new RuntimeException('This invoice is already paid.');
        }
        $inv->update(['status' => 'paid', 'paid_on' => $on ?: today()->toDateString(), 'payment_ref' => $ref]);
        $s = self::current($inv->hotel_id);
        if ($s) {
            $s->update(['renews_on' => Carbon::parse($inv->period_to)->addDay()->toDateString(), 'status' => $s->status === 'trial' ? 'active' : $s->status]);
        }

        return $inv;
    }

    public static function total(SubscriptionInvoice $i): float
    {
        return round((float) $i->amount + (float) $i->gst, 2);
    }
}
