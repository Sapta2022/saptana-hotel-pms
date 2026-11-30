<?php

namespace App\Services;

use App\Models\ChecklistTemplate;
use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Support\Activity;
use App\Support\Tenant;
use RuntimeException;

/**
 * Cleaning work. A room moves dirty -> (task done) clean -> (inspected) inspected.
 * Checkout and room moves create tasks on their own; the manager can add more or generate the day's stay-over plan.
 */
class HousekeepingService
{
    public const TYPES = ['cleaning' => 'Cleaning', 'turndown' => 'Turndown', 'deep_clean' => 'Deep clean', 'inspection' => 'Inspection'];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    /** Items for a new task: this room type's template, else the general one, else the built-in list. */
    public static function checklistFor(Room $room, string $type): array
    {
        $base = ChecklistTemplate::query()->where('active', true)->where('task_type', $type);
        $tpl = (clone $base)->where('room_type_id', $room->room_type_id)->first() ?? (clone $base)->whereNull('room_type_id')->first();
        $items = $tpl?->items ?: ($type === 'cleaning' ? config('hotel.default_checklist') : []);

        return collect($items)->map(fn ($t) => ['text' => $t, 'done' => false])->values()->all();
    }

    /** The housekeeper with the fewest open tasks. */
    public static function leastLoaded(): ?User
    {
        $users = User::query()->where('hotel_id', Tenant::id())->where('role', 'housekeeping')->where('active', true)->get();
        if ($users->isEmpty()) {
            return null;
        }
        $load = HousekeepingTask::query()->whereIn('status', ['pending', 'in_progress'])->whereNotNull('assigned_to')
            ->selectRaw('assigned_to, count(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');

        return $users->sortBy(fn ($u) => [$load[$u->id] ?? 0, $u->id])->first();
    }

    /** Creates a task unless the room already has an open one of that type (that one is returned instead). */
    public static function createTask(Room $room, array $o = []): HousekeepingTask
    {
        $type = $o['type'] ?? 'cleaning';
        $open = HousekeepingTask::query()->where('room_id', $room->id)->where('type', $type)->whereIn('status', ['pending', 'in_progress'])->first();
        if ($open) {
            if (($o['priority'] ?? null) && self::rank($o['priority']) > self::rank($open->priority)) {
                $open->update(['priority' => $o['priority']]);
            }

            return $open;
        }
        $assignee = array_key_exists('assigned_to', $o) ? $o['assigned_to'] : (config('hotel.housekeeping_auto_assign') ? self::leastLoaded()?->id : null);
        $task = HousekeepingTask::create([
            'room_id' => $room->id, 'reservation_id' => $o['reservation_id'] ?? null, 'assigned_to' => $assignee, 'type' => $type,
            'status' => 'pending', 'priority' => $o['priority'] ?? 'normal', 'due_at' => $o['due_at'] ?? null,
            'checklist' => self::checklistFor($room, $type), 'notes' => $o['notes'] ?? null, 'source' => $o['source'] ?? 'manual',
        ]);
        Activity::log('housekeeping.created', $task, self::TYPES[$type].' task for room '.$room->number);
        if ($assignee) {
            Activity::notify('New task: room '.$room->number, self::TYPES[$type].($task->priority !== 'normal' ? ' ('.$task->priority.')' : ''), '/staff', null, $assignee);
        }

        return $task;
    }

    private static function rank(string $p): int
    {
        return array_search($p, array_keys(self::PRIORITIES), true) ?: 0;
    }

    /** Called when a guest leaves or is moved out of a room. A same-day arrival into that room makes it urgent. */
    public static function afterDeparture(Room $room, ?Reservation $res, string $source): HousekeepingTask
    {
        $arriving = Reservation::query()->where('room_id', $room->id)->whereIn('status', ['confirmed', 'pending'])->where('check_in', '<=', today()->toDateString())->exists();
        if ($room->status !== 'out_of_order') {
            $room->update(['status' => 'dirty']);
        }

        return self::createTask($room, [
            'reservation_id' => $res?->id, 'source' => $source, 'priority' => $arriving ? 'high' : 'normal', 'due_at' => $arriving ? now()->addHours(2) : null,
            'notes' => $arriving ? 'Guest arriving today' : null,
        ]);
    }

    public static function assign(HousekeepingTask $task, ?int $userId): void
    {
        $task->update(['assigned_to' => $userId]);
        Activity::log('housekeeping.assigned', $task, 'Room '.$task->room?->number.' assigned to '.($userId ? User::query()->find($userId)?->name : 'nobody'));
        if ($userId) {
            Activity::notify('Task for you: room '.$task->room?->number, self::TYPES[$task->type] ?? $task->type, '/staff', null, $userId);
        }
    }

    public static function start(HousekeepingTask $task): void
    {
        if ($task->status !== 'pending') {
            throw new RuntimeException('This task is already '.str_replace('_', ' ', $task->status).'.');
        }
        $task->update(['status' => 'in_progress', 'started_at' => now(), 'assigned_to' => $task->assigned_to ?: auth()->id()]);
    }

    public static function setItem(HousekeepingTask $task, int $index, bool $done): void
    {
        $list = $task->checklist ?? [];
        if (! isset($list[$index])) {
            throw new RuntimeException('That checklist item does not exist.');
        }
        $list[$index]['done'] = $done;
        $task->update(['checklist' => $list]);
    }

    /** Finishing a cleaning needs every checklist item ticked, unless a supervisor forces it. */
    public static function complete(HousekeepingTask $task, bool $force = false): void
    {
        if (in_array($task->status, ['done', 'skipped'], true)) {
            throw new RuntimeException('This task is already closed.');
        }
        $left = collect($task->checklist ?? [])->where('done', false)->count();
        if ($left && ! $force) {
            throw new RuntimeException($left.' checklist item(s) are not ticked yet.');
        }
        $task->update(['status' => 'done', 'completed_at' => now(), 'started_at' => $task->started_at ?: now()]);
        $room = $task->room;
        if ($room && in_array($task->type, ['cleaning', 'deep_clean'], true) && $room->status !== 'out_of_order') {
            $room->update(['status' => config('hotel.require_inspection') ? 'clean' : 'inspected']);
        }
        Activity::log('housekeeping.done', $task, 'Room '.$room?->number.' '.strtolower(self::TYPES[$task->type] ?? $task->type).' finished'.($left ? ' ('.$left.' items skipped by supervisor)' : ''));
    }

    public static function skip(HousekeepingTask $task, string $reason): void
    {
        if (in_array($task->status, ['done', 'skipped'], true)) {
            throw new RuntimeException('This task is already closed.');
        }
        $task->update(['status' => 'skipped', 'notes' => trim($task->notes."\nSkipped: ".$reason)]);
        Activity::log('housekeeping.skipped', $task, 'Room '.$task->room?->number.' task skipped: '.$reason);
    }

    /** A supervisor checks a clean room. Pass makes it ready to sell; fail sends it back with a high-priority task. */
    public static function inspect(Room $room, bool $pass, ?string $note = null): void
    {
        if ($room->status !== 'clean') {
            throw new RuntimeException('Only a room marked clean can be inspected.');
        }
        if ($pass) {
            $room->update(['status' => 'inspected']);
            Activity::log('housekeeping.inspected', null, 'Room '.$room->number.' passed inspection');

            return;
        }
        $room->update(['status' => 'dirty']);
        self::createTask($room, ['priority' => 'high', 'source' => 'inspection', 'notes' => 'Failed inspection: '.($note ?: 'redo')]);
        Activity::log('housekeeping.inspection_failed', null, 'Room '.$room->number.' failed inspection: '.$note);
    }

    public static function setRoomStatus(Room $room, string $status): void
    {
        if (! in_array($status, ['clean', 'dirty', 'inspected'], true)) {
            throw new RuntimeException('Use the maintenance screen to take a room out of order.');
        }
        if ($room->status === 'out_of_order') {
            throw new RuntimeException('Room '.$room->number.' is out of order. Resolve its maintenance ticket first.');
        }
        $room->update(['status' => $status]);
        Activity::log('room.status', $room, 'Room '.$room->number.' set to '.$status);
    }

    /** Stay-over cleaning for guests already in house, plus a task for any dirty room that has none. Safe to run twice. */
    public static function planDay(): int
    {
        $due = today()->setTime((int) config('hotel.housekeeping_due_hour', 14), 0);
        $made = 0;
        $before = HousekeepingTask::query()->count();
        foreach (Reservation::query()->with('room')->where('status', 'checked_in')->whereNotNull('room_id')->where('check_in', '<', today()->toDateString())->get() as $res) {
            $doneToday = HousekeepingTask::query()->where('room_id', $res->room_id)->where('type', 'cleaning')->whereDate('created_at', today())->exists();
            if ($doneToday || ! $res->room || $res->room->status === 'out_of_order') {
                continue;
            }
            self::createTask($res->room, ['reservation_id' => $res->id, 'source' => 'stayover', 'due_at' => $due, 'notes' => 'Stay-over service']);
        }
        foreach (Room::query()->where('active', true)->where('status', 'dirty')->get() as $room) {
            self::createTask($room, ['source' => 'checkout']);
        }
        $made = HousekeepingTask::query()->count() - $before;

        return $made;
    }

    public static function seedDefaults(): void
    {
        $sets = [
            ['Standard room cleaning', 'cleaning', config('hotel.default_checklist')],
            ['Deep clean', 'deep_clean', ['Move furniture and clean behind', 'Shampoo carpet or scrub floor', 'Wash curtains and cushion covers', 'Descale bathroom fittings', 'Clean AC filters', 'Clean windows inside and out', 'Check mattress and flip', 'Replace worn amenities']],
            ['Evening turndown', 'turndown', ['Turn down the bed', 'Close curtains', 'Replace used towels', 'Empty bins', 'Place water bottles']],
            ['Supervisor inspection', 'inspection', ['Bed made, no stains', 'Bathroom spotless, no odour', 'No dust on surfaces', 'Floor clean', 'All lights, AC and TV work', 'Amenities stocked']],
        ];
        foreach ($sets as [$name, $type, $items]) {
            ChecklistTemplate::query()->firstOrCreate(['name' => $name, 'task_type' => $type], ['items' => $items, 'active' => true, 'hotel_id' => Tenant::id()]);
        }
    }
}
