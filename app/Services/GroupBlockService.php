<?php

namespace App\Services;

use App\Models\GroupBlock;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Support\Activity;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A group block holds N rooms of one type for a run of nights (start_date to end_date, last night included).
 * Held rooms are taken off sale (Availability). Guests are added to the block until it is full; unused rooms
 * go back on sale at the release date, or when the manager releases them.
 */
class GroupBlockService
{
    /** @param array $d name, room_type_id, rooms, start_date, end_date, release_date, rate, company_id, notes */
    public static function create(array $d): GroupBlock
    {
        $from = Carbon::parse($d['start_date']);
        $last = Carbon::parse($d['end_date']);
        if ($last->lt($from)) {
            throw new RuntimeException('The last night cannot be before the first night.');
        }
        if (! empty($d['release_date']) && Carbon::parse($d['release_date'])->gt($from)) {
            throw new RuntimeException('The release date must be on or before the first night.');
        }
        $type = RoomType::query()->findOrFail($d['room_type_id']);
        $rooms = (int) $d['rooms'];
        if ($rooms < 1) {
            throw new RuntimeException('Hold at least one room.');
        }
        $free = Availability::countFor($type, $from, $last->copy()->addDay());
        if ($free < $rooms) {
            throw new RuntimeException('Only '.$free.' '.$type->name.' room(s) are free for every one of those nights.');
        }

        $block = GroupBlock::create([
            'name' => $d['name'], 'company_id' => ($d['company_id'] ?? null) ?: null, 'room_type_id' => $type->id, 'rooms' => $rooms,
            'start_date' => $from->toDateString(), 'end_date' => $last->toDateString(),
            'release_date' => ! empty($d['release_date']) ? Carbon::parse($d['release_date'])->toDateString() : null,
            'rate' => ($d['rate'] ?? null) !== null && $d['rate'] !== '' ? (float) $d['rate'] : null, 'status' => 'held', 'notes' => $d['notes'] ?? null,
        ]);
        Activity::log('group.created', $block, 'Group "'.$block->name.'" holds '.$rooms.' '.$type->name.' room(s)');
        ChannelManager::touchType($type);

        return $block;
    }

    /** Checks a booking may join the block and returns it. Throws RuntimeException if not. */
    public static function checkPickup(int $blockId, RoomType $type, CarbonInterface $from, CarbonInterface $to): GroupBlock
    {
        $block = GroupBlock::query()->find($blockId);
        if (! $block || $block->status !== 'held') {
            throw new RuntimeException('That group block is not holding rooms any more.');
        }
        if ($block->room_type_id !== $type->id) {
            throw new RuntimeException('This group holds '.$block->roomType->name.' rooms only.');
        }
        if ($from->toDateString() < $block->start_date->toDateString() || $to->toDateString() > $block->end_date->copy()->addDay()->toDateString()) {
            throw new RuntimeException('The dates must fall inside the group\'s dates ('.$block->start_date->format('d M').' to '.$block->end_date->copy()->addDay()->format('d M').').');
        }
        $used = self::reservations($block)->get(['check_in', 'check_out']);
        foreach (Availability::nightsBetween($from, $to) as $night) {
            $d = $night->toDateString();
            if ($used->filter(fn ($r) => $r->check_in->toDateString() <= $d && $r->check_out->toDateString() > $d)->count() >= $block->rooms) {
                throw new RuntimeException('The group block is full on '.$night->format('d M').'.');
            }
        }

        return $block;
    }

    public static function reservations(GroupBlock $block)
    {
        return Reservation::query()->where('group_block_id', $block->id)->whereIn('status', Availability::HOLDING);
    }

    /** Most rooms of the block taken on any one night. */
    public static function pickup(GroupBlock $block): int
    {
        $rows = self::reservations($block)->get(['check_in', 'check_out']);
        $max = 0;
        foreach (Availability::nightsBetween($block->start_date, $block->end_date->copy()->addDay()) as $n) {
            $d = $n->toDateString();
            $max = max($max, $rows->filter(fn ($r) => $r->check_in->toDateString() <= $d && $r->check_out->toDateString() > $d)->count());
        }

        return $max;
    }

    /** Put one guest in the block. $d: name, phone, email, check_in, check_out, adults, children. */
    public static function book(GroupBlock $block, array $d): Reservation
    {
        return BookingService::create([
            'room_type_id' => $block->room_type_id, 'group_block_id' => $block->id, 'company_id' => $block->company_id,
            'check_in' => $d['check_in'] ?? $block->start_date->toDateString(),
            'check_out' => $d['check_out'] ?? $block->end_date->copy()->addDay()->toDateString(),
            'adults' => $d['adults'] ?? 2, 'children' => $d['children'] ?? 0, 'name' => $d['name'], 'phone' => $d['phone'] ?? null,
            'email' => $d['email'] ?? null, 'source' => $block->company_id ? 'corporate' : 'agent', 'status' => 'confirmed',
            'notes' => 'Group: '.$block->name,
        ]);
    }

    /** Return the unused rooms to general sale. Guests already in the block keep their rooms. */
    public static function release(GroupBlock $block, string $why = 'Released'): GroupBlock
    {
        if ($block->status !== 'held') {
            throw new RuntimeException('This group is already '.$block->status.'.');
        }
        $block->update(['status' => 'released']);
        Activity::log('group.released', $block, 'Group "'.$block->name.'": '.$why);
        ChannelManager::touchType($block->roomType);

        return $block;
    }

    /**
     * Turn every unused room into a named booking ("Group name - room 3") so the rooming list can be filled in later.
     * After this the block no longer holds rooms; the bookings do.
     */
    public static function convert(GroupBlock $block): int
    {
        if ($block->status !== 'held') {
            throw new RuntimeException('This group is already '.$block->status.'.');
        }

        return DB::transaction(function () use ($block) {
            $made = 0;
            $guest = Guest::query()->firstOrCreate(['name' => $block->name.' (group)', 'phone' => null], ['nationality' => 'Indian']);
            $taken = self::pickup($block);
            for ($i = $taken + 1; $i <= $block->rooms; $i++) {
                BookingService::create([
                    'room_type_id' => $block->room_type_id, 'group_block_id' => $block->id, 'company_id' => $block->company_id, 'guest_id' => $guest->id,
                    'check_in' => $block->start_date->toDateString(), 'check_out' => $block->end_date->copy()->addDay()->toDateString(),
                    'adults' => 2, 'source' => $block->company_id ? 'corporate' : 'agent', 'status' => 'confirmed', 'notes' => 'Group: '.$block->name.' (room '.$i.', guest name to come)',
                ]);
                $made++;
            }
            $block->update(['status' => 'converted']);
            Activity::log('group.converted', $block, 'Group "'.$block->name.'" converted: '.$made.' booking(s) made');

            return $made;
        });
    }

    /** Nightly: release every held block whose release date has arrived. Returns how many. */
    public static function releaseDue(): int
    {
        $n = 0;
        GroupBlock::query()->where('status', 'held')->whereNotNull('release_date')->where('release_date', '<=', today()->toDateString())->get()
            ->each(function ($b) use (&$n) {
                self::release($b, 'release date reached, unused rooms back on sale');
                $n++;
            });

        return $n;
    }
}
