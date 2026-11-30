<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\Availability;
use App\Services\Pricing;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Read-only grid: the price and the rooms left for every room type and night. */
class RateCalendarController extends Controller
{
    public function index(Request $r)
    {
        $from = $r->filled('from') ? Carbon::parse($r->input('from')) : today();
        $days = min(60, max(7, (int) $r->input('days', 21)));
        $plan = $r->filled('plan') ? RatePlan::query()->where('active', true)->find($r->input('plan')) : null;
        $types = RoomType::query()->where('active', true)->orderBy('sort')->get();
        $grid = [];
        foreach ($types as $t) {
            for ($i = 0; $i < $days; $i++) {
                $d = $from->copy()->addDays($i);
                $grid[$t->id][$d->toDateString()] = ['rate' => Pricing::nightlyRate($t, $d, $plan), 'left' => Availability::countFor($t, $d, $d->copy()->addDay())];
            }
        }

        return view('admin.rates.calendar', ['types' => $types, 'grid' => $grid, 'from' => $from, 'days' => $days, 'plan' => $plan, 'plans' => RatePlan::query()->where('active', true)->orderBy('name')->get()]);
    }
}
