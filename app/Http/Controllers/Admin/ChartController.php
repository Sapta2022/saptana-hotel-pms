<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedDate;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Availability;
use App\Services\Pricing;
use App\Support\Activity;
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
        $room = Room::query()->findOrFail($d['room_id']);
        $from = Carbon::parse($d['check_in']);
        $to = $from->copy()->addDays($res->nights());

        if (! Availability::freeRooms($room->room_type_id, $from, $to, $res->id)->contains('id', $room->id)) {
            return response()->json(['message' => 'Room '.$room->number.' is not free for those dates.'], 422);
        }

        $changedDates = $from->toDateString() !== $res->check_in->toDateString();
        $changedType = $room->room_type_id !== $res->room_type_id;
        if ($changedType && Availability::countFor(RoomType::query()->findOrFail($room->room_type_id), $from, $to, $res->id) < 1) {
            return response()->json(['message' => 'No availability in that room type.'], 422);
        }

        $attrs = ['room_id' => $room->id, 'room_type_id' => $room->room_type_id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString()];
        if ($changedDates || $changedType) {
            $type = RoomType::query()->findOrFail($room->room_type_id);
            $q = Pricing::quote($type, $from, $to, $res->adults, $res->children, [], $res->coupon_code, $res->ratePlan);
            $addons = $res->addons;
            $addonsTotal = (float) $addons->sum('total');
            $addonsTax = (float) $addons->sum(fn ($a) => $a->total * $a->gst_rate / 100);
            $attrs += [
                'room_total' => $q['room_total'], 'discount' => $q['discount'], 'nightly_rates' => $q['nightly'],
                'total_amount' => round($q['grand_total'] + $addonsTotal + $addonsTax, 2),
            ];
        }
        $res->update($attrs);
        Activity::log('reservation.moved', $res, $res->reference.' moved to room '.$room->number.' from '.$from->format('d M'));

        return response()->json(['ok' => true]);
    }
}
