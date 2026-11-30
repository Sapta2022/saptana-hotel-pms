<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\Availability;
use App\Services\BookingService;
use App\Services\Pricing;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

class PublicController extends Controller
{
    private function dates(Request $r): array
    {
        $from = $r->filled('check_in') ? Carbon::parse($r->input('check_in')) : null;
        $to = $r->filled('check_out') ? Carbon::parse($r->input('check_out')) : null;
        if ($from && $from->lt(today())) {
            $from = today();
        }
        if ($from && (! $to || $to->lte($from))) {
            $to = $from->copy()->addDay();
        }

        return [$from, $to];
    }

    public function home(Request $r)
    {
        return view('public.home', [
            'types' => RoomType::query()->where('active', true)->orderBy('sort')->limit(3)->get(),
            'offers' => Offer::query()->where('active', true)->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', today()))->limit(3)->get(),
        ]);
    }

    public function rooms(Request $r)
    {
        [$from, $to] = $this->dates($r);
        $adults = max(1, (int) $r->input('adults', 2));
        $types = RoomType::query()->where('active', true)->orderBy('sort')->get()->map(function ($t) use ($from, $to, $adults, $r) {
            $t->left = $from ? Availability::countFor($t, $from, $to) : null;
            $t->fits = $adults <= $t->max_adults + $t->max_children;
            $t->from_price = $from ? Pricing::quote($t, $from, $to, $adults)['room_total'] / max(1, $from->diffInDays($to)) : (float) $t->base_rate;

            return $t;
        });

        return view('public.rooms', compact('types', 'from', 'to', 'adults'));
    }

    public function offers()
    {
        return view('public.offers', [
            'offers' => Offer::query()->where('active', true)->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', today()))->get(),
            'packages' => \App\Models\Package::query()->with('roomType')->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function contact()
    {
        return view('public.contact');
    }

    public function book(Request $r, string $slug)
    {
        $type = RoomType::query()->where('active', true)->where('slug', $slug)->firstOrFail();
        [$from, $to] = $this->dates($r);
        $from ??= today()->addDay();
        $to ??= $from->copy()->addDay();
        $package = $r->filled('package') ? \App\Models\Package::query()->where('active', true)->find($r->input('package')) : null;
        if ($package && ! $r->filled('check_out')) {
            $to = $from->copy()->addDays($package->nights);
        }

        return view('public.book', [
            'type' => $type, 'from' => $from, 'to' => $to,
            'adults' => max(1, (int) $r->input('adults', 2)), 'children' => max(0, (int) $r->input('children', 0)),
            'addons' => Addon::query()->where('active', true)->get(),
            'left' => Availability::countFor($type, $from, $to),
            'plans' => \App\Models\RatePlan::query()->where('active', true)->where('public', true)->whereNull('company_id')->orderBy('name')->get(),
            'packages' => \App\Models\Package::query()->where('active', true)->where(fn ($q) => $q->whereNull('room_type_id')->orWhere('room_type_id', $type->id))->orderBy('name')->get(),
            'package' => $package,
        ]);
    }

    /** Live price for the booking page. */
    public function quote(Request $r)
    {
        $type = RoomType::query()->where('active', true)->findOrFail($r->input('room_type_id'));
        [$from, $to] = $this->dates($r);
        abort_unless($from, 422);
        $addons = collect($r->input('addons', []))->map(fn ($q) => (int) $q)->all();
        [$plan, $package, $planError] = $this->planAndPackage($r, $type);
        $q = Pricing::quote($type, $from, $to, (int) $r->input('adults', 1), (int) $r->input('children', 0), $addons, $r->input('coupon'), $plan, $package ? (float) $package->price : null);
        $nightsN = (int) $from->diffInDays($to);
        if (! $planError && $plan && $nightsN < $plan->min_nights) {
            $planError = 'This rate needs at least '.$plan->min_nights.' nights.';
        }
        if (! $planError && $package && $nightsN !== (int) $package->nights) {
            $planError = 'This package is for exactly '.$package->nights.' night(s).';
        }

        return response()->json(['plan_error' => $planError,
            'nights' => $q['nights'], 'room_total' => $q['room_total'], 'discount' => $q['discount'],
            'addons' => $q['addons'], 'tax_total' => $q['tax_total'], 'grand_total' => $q['grand_total'],
            'coupon_error' => $q['coupon_error'], 'coupon_ok' => (bool) $q['coupon'],
            'left' => Availability::countFor($type, $from, $to),
        ]);
    }

    /** The rate plan and package picked on a booking form. Guests only see public plans that are not tied to a company. */
    private function planAndPackage(Request $r, RoomType $type): array
    {
        $plan = $package = null;
        $err = null;
        if ($r->filled('rate_plan_id')) {
            $plan = \App\Models\RatePlan::query()->where('active', true)->find($r->input('rate_plan_id'));
            if (! $plan || (! auth()->check() && (! $plan->public || $plan->company_id))) {
                $plan = null;
                $err = 'That rate is not available.';
            }
        }
        if ($r->filled('package_id')) {
            $package = \App\Models\Package::query()->where('active', true)->find($r->input('package_id'));
            if (! $package || ($package->room_type_id && $package->room_type_id !== $type->id)) {
                $package = null;
                $err = 'That package is not available for this room.';
            }
        }

        return [$plan, $package, $err];
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'room_type_id' => 'required|integer', 'check_in' => 'required|date|after_or_equal:today', 'check_out' => 'required|date|after:check_in',
            'adults' => 'required|integer|min:1|max:10', 'children' => 'nullable|integer|min:0|max:10',
            'name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:120',
            'special_requests' => 'nullable|string|max:1000', 'coupon' => 'nullable|string|max:40',
            'addons' => 'nullable|array', 'payment_mode' => 'nullable|in:pay_at_hotel,advance_online,online',
            'rate_plan_id' => 'nullable|integer', 'package_id' => 'nullable|integer',
        ]);
        // Website guests may only use public plans that are not tied to a company.
        if (! empty($d['rate_plan_id'])) {
            $ok = \App\Models\RatePlan::query()->where('active', true)->where('public', true)->whereNull('company_id')->whereKey($d['rate_plan_id'])->exists();
            if (! $ok) {
                return back()->withInput()->with('err', 'That rate is not available.');
            }
        }
        $d['addons'] = collect($d['addons'] ?? [])->map(fn ($q) => (int) $q)->filter()->all();
        $d['source'] = 'website';
        // Never leave a guest on a payment page that cannot take money: fall back to pay-at-hotel.
        if (($d['payment_mode'] ?? 'pay_at_hotel') !== 'pay_at_hotel' && ! \App\Services\PaymentGateway::available()) {
            $d['payment_mode'] = 'pay_at_hotel';
        }

        try {
            $res = BookingService::create($d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        if ($res->payment_mode !== 'pay_at_hotel' && \Illuminate\Support\Facades\Route::has('pay.show')) {
            return redirect()->route('pay.show', $res->reference);
        }

        return redirect()->route('confirmed', $res->reference);
    }

    public function confirmed(string $reference)
    {
        $res = Reservation::query()->with(['roomType', 'guest', 'addons'])->where('reference', $reference)->firstOrFail();

        return view('public.confirmed', compact('res'));
    }

    public function manage(Request $r)
    {
        $res = null;
        if ($r->filled('reference')) {
            $res = Reservation::query()->with(['roomType', 'guest'])->where('reference', strtoupper(trim($r->input('reference'))))->first();
            $digits = preg_replace('/\D/', '', (string) $r->input('phone'));
            if (! $res || strlen($digits) < 4 || ! str_ends_with(preg_replace('/\D/', '', (string) $res->guest?->phone), substr($digits, -4))) {
                return view('public.manage', ['res' => null, 'notfound' => true]);
            }
        }

        return view('public.manage', ['res' => $res, 'notfound' => false]);
    }

    public function cancel(Request $r, string $reference)
    {
        $res = Reservation::query()->with('guest')->where('reference', $reference)->firstOrFail();
        $digits = preg_replace('/\D/', '', (string) $r->input('phone'));
        abort_unless(strlen($digits) >= 4 && str_ends_with(preg_replace('/\D/', '', (string) $res->guest?->phone), substr($digits, -4)), 403);

        if ($res->ratePlan && ! $res->ratePlan->refundable) {
            return back()->with('err', 'This booking was made on a non-refundable rate, so it cannot be cancelled online. Please call the hotel on '.($this->hotelPhone()).'.');
        }

        try {
            BookingService::cancel($res, 'Cancelled by guest');
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return redirect()->route('manage')->with('ok', 'Your booking '.$res->reference.' has been cancelled.');
    }

    private function hotelPhone(): string
    {
        return (string) (\App\Support\Tenant::hotel()?->phone ?? 'the front desk');
    }
}
