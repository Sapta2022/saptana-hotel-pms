<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use RuntimeException;

/** Self-service punch from the staff phone. Open to every signed-in staff member. */
class ClockController extends Controller
{
    public function in(Request $r)
    {
        $d = $r->validate(['lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180']);
        try {
            $rec = AttendanceService::clockIn($r->user(), isset($d['lat']) ? (float) $d['lat'] : null, isset($d['lng']) ? (float) $d['lng'] : null);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Clocked in at '.$rec->clock_in->format('H:i').($rec->in_on_site === false ? '. Your location was not at the hotel, so your manager will see a flag.' : '.'));
    }

    public function out(Request $r)
    {
        $d = $r->validate(['lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180']);
        try {
            $rec = AttendanceService::clockOut($r->user(), isset($d['lat']) ? (float) $d['lat'] : null, isset($d['lng']) ? (float) $d['lng'] : null);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Clocked out at '.$rec->clock_out->format('H:i').' ('.AttendanceService::hours($rec).' hours).');
    }
}
