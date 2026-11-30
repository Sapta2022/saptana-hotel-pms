<?php

namespace App\Services;

use App\Models\BlockedDate;
use App\Models\GroupBlock;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class Availability
{
    /** Statuses that hold a room. */
    public const HOLDING = ['pending', 'confirmed', 'checked_in'];

    /**
     * How many rooms of a type can still be sold for every night of the stay.
     * The answer is the lowest number over all nights.
     */
    public static function countFor(RoomType $type, CarbonInterface $from, CarbonInterface $to, ?int $ignoreReservationId = null, ?int $forGroupBlockId = null): int
    {
        $nights = self::nightsBetween($from, $to);
        if (! $nights) {
            return 0;
        }

        $totalRooms = Room::query()->where('room_type_id', $type->id)->where('active', true)->count();

        $reservations = Reservation::query()
            ->where('room_type_id', $type->id)
            ->whereIn('status', self::HOLDING)
            ->where('check_in', '<', $to->toDateString())
            ->where('check_out', '>', $from->toDateString())
            ->when($ignoreReservationId, fn ($q) => $q->where('id', '!=', $ignoreReservationId))
            ->get(['check_in', 'check_out', 'group_block_id']);

        $blocks = BlockedDate::query()
            ->where(fn ($q) => $q->where('room_type_id', $type->id)
                ->orWhereIn('room_id', Room::query()->where('room_type_id', $type->id)->pluck('id')))
            ->where('start_date', '<=', $to->copy()->subDay()->toDateString())
            ->where('end_date', '>=', $from->toDateString())
            ->get();

        $groupBlocks = GroupBlock::query()
            ->where('room_type_id', $type->id)
            ->where('status', 'held')
            ->where('start_date', '<', $to->toDateString())
            ->where('end_date', '>=', $from->toDateString())
            ->get();

        $lowest = $totalRooms;
        foreach ($nights as $night) {
            $d = $night->toDateString();
            $booked = $reservations->filter(fn ($r) => $r->check_in->toDateString() <= $d && $r->check_out->toDateString() > $d)->count();

            $blocked = 0;
            foreach ($blocks as $b) {
                if ($b->start_date->toDateString() <= $d && $b->end_date->toDateString() >= $d) {
                    $blocked += $b->room_id ? 1 : $totalRooms;
                }
            }

            $held = 0;
            foreach ($groupBlocks as $g) {
                if ($forGroupBlockId && $g->id === $forGroupBlockId) {
                    continue;
                }
                if ($g->start_date->toDateString() <= $d && $g->end_date->toDateString() >= $d) {
                    $usedByBlock = $reservations->where('group_block_id', $g->id)->filter(
                        fn ($r) => $r->check_in->toDateString() <= $d && $r->check_out->toDateString() > $d
                    )->count();
                    $held += max(0, $g->rooms - $usedByBlock);
                }
            }

            $lowest = min($lowest, max(0, $totalRooms - $booked - min($totalRooms, $blocked) - $held));
        }

        return $lowest;
    }

    /** @return Collection<int, Carbon> one date per night (check-in date up to the night before check-out) */
    public static function nightsBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $nights = collect();
        $cursor = Carbon::parse($from->toDateString());
        $end = Carbon::parse($to->toDateString());
        while ($cursor->lt($end)) {
            $nights->push($cursor->copy());
            $cursor->addDay();
        }

        return $nights;
    }

    /** Rooms of a type that are free for the whole stay and can be given to a guest. */
    public static function freeRooms(RoomType|int $type, CarbonInterface $from, CarbonInterface $to, ?int $ignoreReservationId = null): Collection
    {
        $typeId = $type instanceof RoomType ? $type->id : $type;

        $busy = Reservation::query()
            ->whereNotNull('room_id')
            ->whereIn('status', self::HOLDING)
            ->where('check_in', '<', $to->toDateString())
            ->where('check_out', '>', $from->toDateString())
            ->when($ignoreReservationId, fn ($q) => $q->where('id', '!=', $ignoreReservationId))
            ->pluck('room_id');

        $blocked = BlockedDate::query()
            ->whereNotNull('room_id')
            ->where('start_date', '<=', $to->copy()->subDay()->toDateString())
            ->where('end_date', '>=', $from->toDateString())
            ->pluck('room_id');

        return Room::query()
            ->where('room_type_id', $typeId)
            ->where('active', true)
            ->where('status', '!=', 'out_of_order')
            ->whereNotIn('id', $busy->merge($blocked)->unique())
            ->orderBy('number')
            ->get();
    }

    /** Free rooms of every type for the dates (used when moving a guest to any room). */
    public static function freeRoomsAll(CarbonInterface $from, CarbonInterface $to, ?int $ignoreReservationId = null): Collection
    {
        return RoomType::query()->orderBy('sort')->get()
            ->flatMap(fn ($t) => self::freeRooms($t, $from, $to, $ignoreReservationId)->each(fn ($r) => $r->setRelation('roomType', $t)));
    }
}
