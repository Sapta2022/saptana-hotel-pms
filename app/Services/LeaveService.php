<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Activity;
use Carbon\Carbon;
use RuntimeException;

class LeaveService
{
    public const TYPES = ['casual' => 'Casual', 'sick' => 'Sick', 'earned' => 'Earned', 'unpaid' => 'Unpaid'];

    public static function days(LeaveRequest|array $l): int
    {
        $from = Carbon::parse($l instanceof LeaveRequest ? $l->from_date : $l['from_date']);
        $to = Carbon::parse($l instanceof LeaveRequest ? $l->to_date : $l['to_date']);

        return $from->diffInDays($to) + 1;
    }

    /** Days left this year for each paid leave type. */
    public static function balance(User $u, ?int $year = null): array
    {
        $year ??= today()->year;
        $out = [];
        foreach (config('hotel.leave_allowance') as $type => $allowed) {
            $used = LeaveRequest::query()->where('user_id', $u->id)->where('type', $type)->where('status', 'approved')
                ->whereYear('from_date', $year)->get()->sum(fn ($l) => self::days($l));
            $out[$type] = ['allowed' => $allowed, 'used' => $used, 'left' => $allowed - $used];
        }

        return $out;
    }

    public static function request(User $u, array $d): LeaveRequest
    {
        $from = Carbon::parse($d['from_date']);
        $to = Carbon::parse($d['to_date']);
        if ($to->lt($from)) {
            throw new RuntimeException('The last day cannot be before the first day.');
        }
        if ($from->lt(today()->subDays(7)) || $from->gt(today()->addYear())) {
            throw new RuntimeException('Leave can start from a week ago up to a year ahead.');
        }
        $clash = LeaveRequest::query()->where('user_id', $u->id)->whereIn('status', ['pending', 'approved'])
            ->where('from_date', '<=', $to->toDateString())->where('to_date', '>=', $from->toDateString())->exists();
        if ($clash) {
            throw new RuntimeException('You already have leave requested or approved on those dates.');
        }
        $l = LeaveRequest::create(['user_id' => $u->id, 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
            'type' => $d['type'], 'reason' => $d['reason'] ?? null, 'status' => 'pending']);
        Activity::log('leave.requested', $l, $u->name.' asked for '.self::days($l).' day(s) '.$d['type'].' leave from '.$from->format('d M'));
        Activity::notify('Leave request', $u->name.': '.$from->format('d M').' to '.$to->format('d M').' ('.$d['type'].')', '/admin/hr/leave', 'manager');

        return $l;
    }

    /** Approving paid leave beyond the yearly allowance needs "approve as unpaid". */
    public static function decide(LeaveRequest $l, string $status, User $by, bool $asUnpaid = false): void
    {
        if ($l->status !== 'pending') {
            throw new RuntimeException('This request was already '.$l->status.'.');
        }
        if ($status === 'approved') {
            if ($asUnpaid) {
                $l->type = 'unpaid';
            } elseif ($l->type !== 'unpaid') {
                $left = self::balance($l->user, $l->from_date->year)[$l->type]['left'] ?? 0;
                if (self::days($l) > $left) {
                    throw new RuntimeException($l->user->name.' has only '.max(0, $left).' '.$l->type.' day(s) left. Approve it as unpaid, or reject.');
                }
            }
        }
        $l->update(['status' => $status, 'type' => $l->type, 'decided_by' => $by->id, 'decided_at' => now()]);
        Activity::log('leave.'.$status, $l, ucfirst($status).' '.$l->user->name.'\'s leave from '.$l->from_date->format('d M'));
        Activity::notify('Leave '.$status, $l->from_date->format('d M').' to '.$l->to_date->format('d M'), '/staff', null, $l->user_id);
    }

    public static function cancel(LeaveRequest $l, User $by): void
    {
        if ($l->user_id !== $by->id && ! $by->hasRole('manager')) {
            throw new RuntimeException('That is not your request.');
        }
        if ($l->status === 'approved' && $l->from_date->lte(today()) && ! $by->hasRole('manager')) {
            throw new RuntimeException('Leave that has already started can only be changed by a manager.');
        }
        $l->delete();
        Activity::log('leave.cancelled', null, 'Leave request cancelled');
    }
}
