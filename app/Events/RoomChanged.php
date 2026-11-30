<?php

namespace App\Events;

use App\Models\Reservation;
use App\Models\Room;

class RoomChanged
{
    public function __construct(public Reservation $reservation, public ?Room $from, public Room $to)
    {
    }
}
