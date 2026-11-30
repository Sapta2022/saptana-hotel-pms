<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\RosterShift;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tenant;
use Carbon\Carbon;
use RuntimeException;

/**
 * Clock in and out from the staff phone. The phone shares its location; we compare it with the hotel's
 * coordinates. This is a check, not proof: a determined person can fake a GPS position, so off-site and
 * missing-location clock-ins are flagged for the manager instead of being trusted blindly.
 */
class AttendanceService
{
    /** Straight-line distance in metres between two coordinates. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    /** @return array{lat:float,lng:float,radius:int}|null */
    public static function site(): ?array
    {
        $h = Tenant::hotel();

        return $h && $h->latitude !== null && $h->longitude !== null
            ? ['lat' => (float) $h->latitude, 'lng' => (float) $h->longitude, 'radius' => (int) ($h->attendance_radius_m ?: 150)] : null;
    }

    public static function open(User $u): ?AttendanceRecord
    {
        return AttendanceRecord::query()->where('user_id', $u->id)->whereNotNull('clock_in')->whereNull('clock_out')->where('clock_in', '>', now()->subHours(20))->latest('id')->first();
    }

    public static function todayRecord(User $u): ?AttendanceRecord
    {
        return AttendanceRecord::query()->where('user_id', $u->id)->whereDate('work_date', today())->latest('id')->first();
    }

    /** Works out distance and on-site flag for a position (null position = location not shared). */
    private static function locate(?float $lat, ?float $lng): array
    {
        $site = self::site();
        if (! $site) {
            return [null, null]; // the hotel has not set its coordinates, so nothing to compare with
        }
        if ($lat === null || $lng === null) {
            if (config('hotel.attendance_block_offsite')) {
                throw new RuntimeException('Share your location to clock in.');
            }

            return [null, false];
        }
        $d = self::distance($site['lat'], $site['lng'], $lat, $lng);
        if ($d > $site['radius'] && config('hotel.attendance_block_offsite')) {
            throw new RuntimeException('You are about '.$d.' m from the hotel. Move closer to clock in.');
        }

        return [$d, $d <= $site['radius']];
    }

    public static function clockIn(User $u, ?float $lat = null, ?float $lng = null, ?string $note = null): AttendanceRecord
    {
        if (self::open($u)) {
            throw new RuntimeException('You are already clocked in.');
        }
        if (self::todayRecord($u)?->clock_out) {
            throw new RuntimeException('You already clocked out today. Ask a manager to correct it if that was a mistake.');
        }
        [$dist, $on] = self::locate($lat, $lng);
        $rec = AttendanceRecord::create([
            'user_id' => $u->id, 'work_date' => today()->toDateString(), 'clock_in' => now(), 'in_lat' => $lat, 'in_lng' => $lng,
            'in_distance_m' => $dist, 'in_on_site' => $on, 'note' => $note,
        ]);
        Activity::log('attendance.in', $rec, $u->name.' clocked in'.($on === false ? ' (off site)' : ''));
        if ($on === false) {
            Activity::notify('Off-site clock-in', $u->name.' clocked in away from the hotel'.($dist ? ' (~'.$dist.' m)' : ' without sharing location'), '/admin/hr/attendance', 'manager');
        }

        return $rec;
    }

    public static function clockOut(User $u, ?float $lat = null, ?float $lng = null): AttendanceRecord
    {
        $rec = self::open($u) ?? throw new RuntimeException('You are not clocked in.');
        $site = self::site();
        $on = null;
        if ($site && $lat !== null && $lng !== null) {
            $on = self::distance($site['lat'], $site['lng'], $lat, $lng) <= $site['radius'];
        } elseif ($site) {
            $on = false;
        }
        $rec->update(['clock_out' => now(), 'out_lat' => $lat, 'out_lng' => $lng, 'out_on_site' => $on]);
        Activity::log('attendance.out', $rec, $u->name.' clocked out');

        return $rec;
    }

    public static function hours(AttendanceRecord $r): ?float
    {
        return $r->clock_in && $r->clock_out ? round($r->clock_in->diffInMinutes($r->clock_out) / 60, 2) : null;
    }

    /** Minutes late against the rostered start, or null when there is no shift or the person was not late. */
    public static function lateMinutes(AttendanceRecord $r): ?int
    {
        $shift = RosterShift::query()->where('user_id', $r->user_id)->whereDate('shift_date', $r->work_date)->first();
        if (! $shift || ! $shift->starts_at || ! $r->clock_in) {
            return null;
        }
        $start = Carbon::parse($r->work_date->toDateString().' '.$shift->starts_at);
        $late = (int) $start->diffInMinutes($r->clock_in, false);

        return $late > (int) config('hotel.late_grace_minutes', 15) ? $late : null;
    }

    /** Manager fixes a forgotten or wrong punch. Always logged with a reason. */
    public static function correct(AttendanceRecord $r, ?string $in, ?string $out, string $reason): void
    {
        $date = $r->work_date->toDateString();
        $ci = $in ? Carbon::parse($date.' '.$in) : $r->clock_in;
        $co = $out ? Carbon::parse($date.' '.$out) : $r->clock_out;
        if ($ci && $co && $co->lte($ci)) {
            $co = $co->addDay(); // finished after midnight
        }
        $r->update(['clock_in' => $ci, 'clock_out' => $co, 'note' => trim(($r->note ? $r->note."\n" : '').'Corrected: '.$reason)]);
        Activity::log('attendance.corrected', $r, 'Attendance of '.$r->user?->name.' on '.$date.' corrected: '.$reason);
    }
}
