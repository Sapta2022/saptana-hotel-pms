<?php

namespace App\Services;

use App\Models\RosterShift;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RosterService
{
    /** Staff who sign in to this hotel (the owner and chain managers are not rostered). */
    public static function staff()
    {
        return User::query()->where('hotel_id', Tenant::id())->where('active', true)->where('role', '!=', 'owner')->orderBy('name')->get();
    }

    public static function monday(Carbon $d): Carbon
    {
        return $d->copy()->startOfWeek(Carbon::MONDAY);
    }

    /** @return array<int, array<string, RosterShift>> user id => date => shift */
    public static function week(Carbon $monday): array
    {
        $out = [];
        foreach (RosterShift::query()->whereBetween('shift_date', [$monday->toDateString(), $monday->copy()->addDays(6)->toDateString()])->get() as $s) {
            $out[$s->user_id][$s->shift_date->toDateString()] = $s;
        }

        return $out;
    }

    /** Saves a whole week. $grid is [userId => [date => shiftKey]]; a blank value clears that day. */
    public static function save(Carbon $monday, array $grid): int
    {
        $end = $monday->copy()->addDays(6);
        $valid = self::staff()->pluck('id')->all();
        $shifts = config('hotel.shifts');
        $n = 0;
        DB::transaction(function () use ($grid, $monday, $end, $valid, $shifts, &$n) {
            foreach ($grid as $userId => $days) {
                if (! in_array((int) $userId, $valid, true)) {
                    throw new RuntimeException('Unknown staff member in the roster.');
                }
                foreach ($days as $date => $key) {
                    $d = Carbon::parse($date);
                    if ($d->lt($monday) || $d->gt($end)) {
                        throw new RuntimeException('A date is outside this week.');
                    }
                    if ($key === null || $key === '') {
                        RosterShift::query()->where('user_id', $userId)->whereDate('shift_date', $d)->delete();
                        continue;
                    }
                    if (! isset($shifts[$key])) {
                        throw new RuntimeException('Unknown shift "'.$key.'".');
                    }
                    RosterShift::query()->updateOrCreate(
                        ['user_id' => (int) $userId, 'shift_date' => $d->toDateString()],
                        ['shift' => $key, 'starts_at' => $shifts[$key][1], 'ends_at' => $shifts[$key][2]]
                    );
                    $n++;
                }
            }
        });
        Activity::log('roster.saved', null, 'Roster for the week of '.$monday->format('d M').' saved');

        return $n;
    }

    public static function copyWeek(Carbon $from, Carbon $to): int
    {
        $n = 0;
        foreach (RosterShift::query()->whereBetween('shift_date', [$from->toDateString(), $from->copy()->addDays(6)->toDateString()])->get() as $s) {
            $target = $to->copy()->addDays($from->diffInDays($s->shift_date));
            RosterShift::query()->updateOrCreate(['user_id' => $s->user_id, 'shift_date' => $target->toDateString()], ['shift' => $s->shift, 'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at]);
            $n++;
        }

        return $n;
    }
}
