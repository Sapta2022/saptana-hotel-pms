<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\HotelSubscription;
use App\Models\OnboardingTask;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\HotelProvisioner;
use App\Services\Onboarding;
use App\Services\ReportService;
use App\Services\Subscriptions;
use App\Support\AppSettings;
use App\Support\Tenant;
use Illuminate\Http\Request;
use RuntimeException;

/** Owner-only: every hotel side by side, new hotels, and the subscription side of selling the system. */
class ChainController extends Controller
{
    public function index()
    {
        $rows = [];
        foreach (Hotel::query()->orderBy('id')->get() as $h) {
            $rows[] = Tenant::as($h->id, function () use ($h) {
                $day = ReportService::day(today());
                $mtd = 0.0;
                $received = 0.0;
                for ($d = today()->startOfMonth(); $d->lte(today()); $d->addDay()) {
                    $x = ReportService::day($d->copy());
                    $mtd += $x['total_revenue'];
                    $received += $x['received'];
                }
                $sub = Subscriptions::current($h->id);

                return [
                    'hotel' => $h, 'rooms' => Room::query()->where('active', true)->count(), 'day' => $day, 'mtd' => round($mtd, 2), 'received' => round($received, 2),
                    'arriving' => Reservation::query()->where('status', 'confirmed')->where('check_in', today()->toDateString())->count(),
                    'staff' => User::query()->where('hotel_id', $h->id)->where('role', '!=', 'owner')->count(), 'sub' => $sub, 'due' => (float) SubscriptionInvoice::query()->where('hotel_id', $h->id)->where('status', 'due')->get()->sum(fn ($i) => Subscriptions::total($i)),
                    'onboarding' => Onboarding::progress(),
                ];
            });
        }
        $c = collect($rows);

        return view('admin.chain.index', [
            'multi' => AppSettings::multiHotel(), 'sell' => AppSettings::sellPlans(), 'rows' => $rows, 'plans' => SubscriptionPlan::query()->where('active', true)->orderBy('monthly_price')->get(),
            'totals' => ['rooms' => $c->sum('rooms'), 'occupied' => $c->sum(fn ($r) => $r['day']['rooms_occupied']), 'available' => $c->sum(fn ($r) => $r['day']['rooms_available']),
                'today' => $c->sum(fn ($r) => $r['day']['total_revenue']), 'mtd' => $c->sum('mtd'), 'due' => $c->sum('due')],
        ]);
    }

    /** The owner switches subscription selling (plans, limits, billing) on or off. Off by default. */
    public function selling(Request $r)
    {
        AppSettings::set('sell_plans', $r->boolean('on') ? '1' : '0');

        return redirect()->route('admin.chain.index')->with('ok', $r->boolean('on') ? 'Plans and subscription billing are on.' : 'Plans and subscription billing are off. Every feature is on for every hotel.');
    }

    /** The owner switches "I run more than one hotel" on (or back off while there is still only one hotel). */
    public function multi(Request $r)
    {
        $on = $r->boolean('on');
        if (! $on && Hotel::query()->count() > 1) {
            return back()->with('err', 'You have more than one hotel, so this cannot be turned off.');
        }
        AppSettings::set('multi_hotel', $on ? '1' : '0');

        return redirect()->route('admin.chain.index')->with('ok', $on ? 'Multiple hotels is on. You can now add another hotel.' : 'Back to a single hotel.');
    }

    public function store(Request $r)
    {
        if (! AppSettings::multiHotel()) {
            return redirect()->route('admin.chain.index')->with('err', 'Turn on "multiple hotels" first.');
        }
        $d = $r->validate([
            'name' => 'required|string|max:120', 'city' => 'nullable|string|max:80', 'state' => 'nullable|string|max:80', 'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120', 'gstin' => 'nullable|string|max:20', 'domain' => 'nullable|string|max:120|unique:hotels,domain',
            'manager_name' => 'required|string|max:120', 'manager_email' => 'required|email|max:120|unique:users,email', 'plan_id' => 'nullable|integer', 'sample_rooms' => 'nullable|boolean',
        ]);
        $d['sample_rooms'] = $r->boolean('sample_rooms');
        $made = HotelProvisioner::create($d);

        return redirect()->route('admin.chain.hotel', $made['hotel'])->with('ok', 'Hotel created. Manager login: '.$made['manager']->email.' / '.$made['password'].' (shown once, ask them to change it).');
    }

    public function hotel(Hotel $hotel)
    {
        $data = Tenant::as($hotel->id, fn () => [
            'tasks' => OnboardingTask::query()->orderBy('sort')->get(), 'progress' => Onboarding::progress(), 'rooms' => Room::query()->count(),
            'users' => User::query()->where('hotel_id', $hotel->id)->count(),
        ]);

        return view('admin.chain.hotel', $data + [
            'hotel' => $hotel, 'sub' => Subscriptions::current($hotel->id), 'plans' => SubscriptionPlan::query()->orderBy('monthly_price')->get(),
            'invoices' => SubscriptionInvoice::query()->where('hotel_id', $hotel->id)->orderByDesc('id')->get(),
        ]);
    }

    public function update(Request $r, Hotel $hotel)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'city' => 'nullable|string|max:80', 'state' => 'nullable|string|max:80', 'address' => 'nullable|string|max:200', 'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120', 'gstin' => 'nullable|string|max:20', 'domain' => 'nullable|string|max:120|unique:hotels,domain,'.$hotel->id,
        ]);
        $d['domain'] = ($d['domain'] ?? null) ?: null;
        $hotel->update($d);

        return back()->with('ok', 'Hotel details saved.');
    }

    public function saveSubscription(Request $r, Hotel $hotel)
    {
        $d = $r->validate([
            'subscription_plan_id' => 'required|integer|exists:subscription_plans,id', 'status' => 'required|in:trial,active,paused,ended', 'starts_on' => 'required|date',
            'renews_on' => 'nullable|date', 'contract_months' => 'required|integer|min:1|max:60', 'advance_months' => 'required|integer|min:1|max:24',
            'custom_price' => 'nullable|numeric|min:0', 'extra_modules' => 'nullable|array', 'extra_modules.*' => 'in:'.implode(',', Subscriptions::OPTIONAL), 'notes' => 'nullable|string|max:1000',
        ]);
        $d['extra_modules'] = array_values($d['extra_modules'] ?? []);
        $sub = HotelSubscription::query()->where('hotel_id', $hotel->id)->latest('id')->first();
        $sub ? $sub->update($d) : HotelSubscription::create($d + ['hotel_id' => $hotel->id]);

        return back()->with('ok', 'Subscription saved.');
    }

    public function toggle(Hotel $hotel)
    {
        if ($hotel->active && Hotel::query()->where('active', true)->count() <= 1) {
            return back()->with('err', 'You cannot switch off the only active hotel.');
        }
        $hotel->update(['active' => ! $hotel->active]);

        return back()->with('ok', $hotel->name.($hotel->active ? ' is live again.' : ' is switched off. Its website and logins stop working until you switch it on.'));
    }

    public function invoice(Request $r, Hotel $hotel)
    {
        $months = $r->validate(['months' => 'nullable|integer|min:1|max:24'])['months'] ?? null;
        try {
            $inv = Subscriptions::invoice(Subscriptions::current($hotel->id) ?? throw new RuntimeException('Save a subscription first.'), $months);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Invoice '.$inv->number.' raised.');
    }

    public function pay(Request $r, SubscriptionInvoice $invoice)
    {
        $d = $r->validate(['paid_on' => 'nullable|date', 'payment_ref' => 'nullable|string|max:80']);
        try {
            Subscriptions::markPaid($invoice, $d['paid_on'] ?? null, $d['payment_ref'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Marked paid.');
    }

    public function showInvoice(SubscriptionInvoice $invoice)
    {
        return view('admin.chain.invoice', ['i' => $invoice->load('hotel'), 'sub' => Subscriptions::current($invoice->hotel_id), 'total' => Subscriptions::total($invoice)]);
    }

    public function invoicesCsv()
    {
        $rows = SubscriptionInvoice::query()->with('hotel')->orderBy('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Invoice', 'Hotel', 'From', 'To', 'Amount', 'GST', 'Total', 'Status', 'Paid on', 'Reference']);
            foreach ($rows as $i) {
                fputcsv($f, [$i->number, $i->hotel?->name, $i->period_from->toDateString(), $i->period_to->toDateString(), $i->amount, $i->gst, Subscriptions::total($i), $i->status, $i->paid_on?->toDateString(), $i->payment_ref]);
            }
            fclose($f);
        }, 'subscription-invoices.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
