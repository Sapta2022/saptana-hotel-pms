<?php

namespace App\Services;

use App\Models\HousekeepingTask;
use App\Models\MaintenanceTicket;
use App\Models\Reservation;
use App\Models\Room;
use App\Support\Activity;
use RuntimeException;

/** Repair tickets. A ticket that blocks a room takes it out of sale until it is resolved. */
class MaintenanceService
{
    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    public static function report(array $d): MaintenanceTicket
    {
        $room = ! empty($d['room_id']) ? Room::query()->find($d['room_id']) : null;
        $blocks = ! empty($d['blocks_room']) && $room;
        if ($blocks && Reservation::query()->where('room_id', $room->id)->where('status', 'checked_in')->exists()) {
            throw new RuntimeException('Room '.$room->number.' has a guest in house. Move the guest first, or log the ticket without blocking the room.');
        }
        $ticket = MaintenanceTicket::create([
            'room_id' => $room?->id, 'title' => $d['title'], 'description' => $d['description'] ?? null, 'area' => $d['area'] ?? null,
            'priority' => $d['priority'] ?? 'normal', 'status' => 'open', 'blocks_room' => $blocks, 'photo_path' => $d['photo_path'] ?? null,
            'reported_by' => auth()->id(), 'assigned_to' => $d['assigned_to'] ?? null,
            'prev_room_status' => $blocks ? $room->status : null,
        ]);
        if ($blocks) {
            $room->update(['status' => 'out_of_order']);
            $affected = Reservation::query()->where('room_id', $room->id)->whereIn('status', ['confirmed', 'pending'])
                ->where('check_in', '<=', today()->addDays(7)->toDateString())->count();
            if ($affected) {
                Activity::notify('Room '.$room->number.' blocked', $affected.' booking(s) in the next 7 days are assigned to it: move them', '/admin/chart', 'manager');
            }
        }
        Activity::log('maintenance.reported', $ticket, $ticket->title.($room ? ' (room '.$room->number.')' : '').($blocks ? ' - room blocked' : ''));
        $where = $room ? 'Room '.$room->number : ($ticket->area ?: 'Property');
        Activity::notify('Maintenance: '.$ticket->title, $where.' - '.$ticket->priority, '/admin/maintenance', 'maintenance');
        if (in_array($ticket->priority, ['high', 'urgent'], true)) {
            Activity::notify('Urgent repair: '.$ticket->title, $where, '/admin/maintenance', 'manager');
        }

        return $ticket;
    }

    public static function assign(MaintenanceTicket $t, ?int $userId): void
    {
        $t->update(['assigned_to' => $userId, 'status' => $t->status === 'open' && $userId ? 'in_progress' : $t->status]);
        Activity::log('maintenance.assigned', $t, $t->title.' assigned');
        if ($userId) {
            Activity::notify('Repair assigned to you', $t->title, '/staff', null, $userId);
        }
    }

    public static function start(MaintenanceTicket $t): void
    {
        if ($t->status === 'resolved') {
            throw new RuntimeException('This ticket is already resolved.');
        }
        $t->update(['status' => 'in_progress', 'assigned_to' => $t->assigned_to ?: auth()->id()]);
    }

    /** Resolving frees the room once no other ticket blocks it; the room then needs a clean before sale. */
    public static function resolve(MaintenanceTicket $t, string $resolution): void
    {
        if ($t->status === 'resolved') {
            throw new RuntimeException('This ticket is already resolved.');
        }
        $t->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => $resolution]);
        $room = $t->room;
        if ($t->blocks_room && $room) {
            $stillBlocked = MaintenanceTicket::query()->where('room_id', $room->id)->where('blocks_room', true)->where('status', '!=', 'resolved')->exists();
            if (! $stillBlocked) {
                $room->update(['status' => 'dirty']);
                HousekeepingService::createTask($room, ['source' => 'repair', 'priority' => 'high', 'notes' => 'Clean after repair: '.$t->title]);
            }
        }
        Activity::log('maintenance.resolved', $t, $t->title.' resolved: '.$resolution);
    }

    public static function reopen(MaintenanceTicket $t): void
    {
        if ($t->status !== 'resolved') {
            return;
        }
        $t->update(['status' => 'open', 'resolved_at' => null, 'resolution' => null]);
        if ($t->blocks_room && $t->room && $t->room->status !== 'out_of_order') {
            $t->room->update(['status' => 'out_of_order']);
        }
        Activity::log('maintenance.reopened', $t, $t->title.' reopened');
    }
}
