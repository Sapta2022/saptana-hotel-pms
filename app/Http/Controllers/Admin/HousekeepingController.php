<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\HousekeepingService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use RuntimeException;

class HousekeepingController extends Controller
{
    public function index(Request $r)
    {
        $rooms = Room::query()->with('roomType')->where('active', true)->orderBy('floor')->orderBy('number')->get();
        $occupied = Reservation::query()->where('status', 'checked_in')->pluck('room_id')->filter()->all();
        $arriving = Reservation::query()->whereIn('status', ['confirmed', 'pending'])->where('check_in', '<=', today()->toDateString())->whereNotNull('room_id')->pluck('room_id')->all();
        $open = HousekeepingTask::query()->with(['room', 'assignee'])->whereIn('status', ['pending', 'in_progress'])
            ->when($r->filled('mine'), fn ($q) => $q->where('assigned_to', auth()->id()))
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderBy('id')->get();
        $doneToday = HousekeepingTask::query()->with(['room', 'assignee'])->where('status', 'done')->whereDate('completed_at', today())->latest('completed_at')->limit(30)->get();

        return view('admin.housekeeping.index', [
            'rooms' => $rooms->groupBy(fn ($x) => $x->floor ?: 'Rooms'), 'occupied' => $occupied, 'arriving' => $arriving,
            'counts' => $rooms->countBy('status'), 'open' => $open, 'doneToday' => $doneToday,
            'toInspect' => $rooms->where('status', 'clean'),
            'staff' => User::query()->where('hotel_id', Tenant::id())->where('role', 'housekeeping')->where('active', true)->orderBy('name')->get(),
            'allRooms' => $rooms, 'mine' => $r->filled('mine'),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['room_id' => 'required|integer', 'type' => 'required|in:'.implode(',', array_keys(HousekeepingService::TYPES)),
            'priority' => 'required|in:'.implode(',', array_keys(HousekeepingService::PRIORITIES)), 'assigned_to' => 'nullable|integer', 'notes' => 'nullable|string|max:300']);
        $room = Room::query()->findOrFail($d['room_id']);
        $opts = ['type' => $d['type'], 'priority' => $d['priority'], 'notes' => $d['notes'] ?? null, 'source' => 'manual'];
        if (! empty($d['assigned_to'])) {
            $opts['assigned_to'] = (int) $d['assigned_to'];
        }
        HousekeepingService::createTask($room, $opts);

        return back()->with('ok', 'Task added for room '.$room->number.'.');
    }

    public function plan()
    {
        $n = HousekeepingService::planDay();

        return back()->with('ok', $n ? $n.' task(s) created for today.' : 'Nothing new to plan: every room that needs service already has a task.');
    }

    public function assign(Request $r, HousekeepingTask $task)
    {
        $d = $r->validate(['assigned_to' => 'nullable|integer']);
        HousekeepingService::assign($task, $d['assigned_to'] ?? null);

        return back()->with('ok', 'Task assigned.');
    }

    public function start(HousekeepingTask $task)
    {
        return $this->guard(fn () => HousekeepingService::start($task), 'Started.');
    }

    public function item(Request $r, HousekeepingTask $task)
    {
        $d = $r->validate(['index' => 'required|integer|min:0', 'done' => 'nullable|boolean']);

        return $this->guard(fn () => HousekeepingService::setItem($task, $d['index'], $r->boolean('done')), null);
    }

    public function complete(Request $r, HousekeepingTask $task)
    {
        $force = $r->boolean('force') && auth()->user()->hasRole('manager', 'front_desk');

        return $this->guard(fn () => HousekeepingService::complete($task, $force), 'Room '.$task->room?->number.' done.');
    }

    public function skip(Request $r, HousekeepingTask $task)
    {
        $d = $r->validate(['reason' => 'required|string|max:200']);

        return $this->guard(fn () => HousekeepingService::skip($task, $d['reason']), 'Task skipped.');
    }

    public function inspect(Request $r, Room $room)
    {
        abort_unless(auth()->user()->hasRole('manager', 'front_desk'), 403);
        $d = $r->validate(['result' => 'required|in:pass,fail', 'note' => 'nullable|string|max:200']);

        return $this->guard(fn () => HousekeepingService::inspect($room, $d['result'] === 'pass', $d['note'] ?? null), $d['result'] === 'pass' ? 'Room '.$room->number.' is ready to sell.' : 'Room '.$room->number.' sent back for cleaning.');
    }

    public function roomStatus(Request $r, Room $room)
    {
        $d = $r->validate(['status' => 'required|in:clean,dirty,inspected']);

        return $this->guard(fn () => HousekeepingService::setRoomStatus($room, $d['status']), 'Room '.$room->number.' set to '.$d['status'].'.');
    }

    private function guard(callable $fn, ?string $ok)
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return $ok ? back()->with('ok', $ok) : back();
    }
}
