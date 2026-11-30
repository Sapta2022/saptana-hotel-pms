<?php

namespace App\Listeners;

use App\Events\GuestCheckedOut;
use App\Events\RoomChanged;
use App\Services\HousekeepingService;

/** Departures and room moves leave a dirty room behind: put a cleaning task on the board. */
class CreateCleaningTask
{
    public function handleCheckout(GuestCheckedOut $e): void
    {
        $res = $e->reservation->loadMissing('room');
        if ($res->room) {
            HousekeepingService::afterDeparture($res->room, $res, 'checkout');
        }
    }

    public function handleRoomChange(RoomChanged $e): void
    {
        if ($e->from) {
            HousekeepingService::afterDeparture($e->from, $e->reservation, 'room_change');
        }
    }
}
