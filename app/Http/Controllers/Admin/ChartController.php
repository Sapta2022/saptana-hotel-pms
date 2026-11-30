<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedDate;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Availability;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ChartController extends Controller
{
    public function index(Request $r)
    {
        $start = $r->filled('from') ? Carbon::parse($r->input('from')) : today();
        $days = 21;
        $end = $start->copy()->addDays($days);
        $dates = collect(range(0, $days - 1))->map(fn ($i) => $start->copy()->addDays($i));

        $reservations = Reservation::query()->with('guest')
            ->whereIn('status', ['pending', 'confirmed', 'checked_in', 'checked_out'])
            ->where('check_in', '<', $end->toDateString())->where('check_out', '>', $start->toDateString())->get();
        $blocks = BlockedDate::query()->whereNotNull('room_id')
            ->where('start_date', '<', $end->toDateString())->where('end_date', '>=', $start->toDateString())->get();

        $types = RoomType::query()->orderBy('sort')->get();
        $rooms = Room::query()->where('active', true)->orderBy('number')->get()->groupBy('room_type_id');

        $rows = [];
        foreach ($types as $type) {
            foreach ($rooms->get($type->id, collect()) as $room) {
                $cells = [];
                $i = 0;
                while ($i < $days) {
                    $d = $dates[$i];
                    $res = $reservations->first(fn ($x) => $x->room_id === $room->id && $x->check_in->lte($d) && $x->check_out->gt($d));
                    if ($res) {
                        $span = min($days - $i, (int) $d->diffInDays($res->check_out));
                        $cells[] = ['res' => $res, 'span' => max(1, $span), 'date' => $d->toDateString()];
                        $i += max(1, $span);
                        continue;
                    }
                    $blocked = $blocks->first(fn ($b) => $b->room_id === $room->id && $b->start_date->lte($d) && $b->end_date->gte($d));
                    $cells[] = ['res' => null, 'blocked' => (bool) $blocked, 'span' => 1, 'date' => $d->toDateString()];
                    $i++;
                }
                $rows[] = ['type' => $type, 'room' => $room, 'cells' => $cells];
            }
        }

        $unassigned = $reservations->whereNull('room_id')->whereIn('status', ['pending', 'confirmed']);

        return view('admin.chart', compact('start', 'dates', 'rows', 'unassigned', 'days'));
    }

    /** Drag and drop: move a booking to another room and/or start date, keeping the number of nights. */
    public function move(Request $r)
    {
        $d = $r->validate(['reservation_id' => 'required|integer', 'room_id' => 'required|integer', 'check_in' => 'required|date']);
        $res = Reservation::query()->findOrFail($d['reservation_id']);
        if (! in_array($res->status, ['pending', 'confirmed'], true)) {
            return response()->json(['message' => 'Only upcoming bookings can be moved.'], 422);
        }
        $from = Carbon::parse($d['check_in']);
        try {
            BookingService::reschedule($res, $from, $from->copy()->addDays($res->nights()), (int) $d['room_id']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }
}
