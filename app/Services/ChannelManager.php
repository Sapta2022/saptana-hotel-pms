<?php

namespace App\Services;

use App\Models\ChannelConnection;
use App\Models\ChannelSyncLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Support\Activity;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Channel manager link (OTA distribution).
 *
 * Out: availability and rate for each room type and night, pushed to the channel manager.
 * In: bookings, changes and cancellations, accepted from a webhook (or the "simulate" form in demo mode).
 *
 * Statuses: not_connected (nothing happens), demo (pushes are only logged), live (pushes go to the endpoint saved
 * in the connection). The live driver posts a plain JSON document; a vendor adapter (Channex, SiteMinder, eZee...)
 * is written once the hotel picks a vendor and gives sandbox keys.
 */
class ChannelManager
{
    public const PROVIDERS = ['demo' => 'Demo (no vendor)', 'custom_http' => 'Custom HTTP endpoint', 'channex' => 'Channex (adapter not written yet)', 'siteminder' => 'SiteMinder (adapter not written yet)', 'ezee' => 'eZee (adapter not written yet)'];

    public static function connection(): ?ChannelConnection
    {
        return ChannelConnection::query()->first();
    }

    public static function active(): ?ChannelConnection
    {
        $c = self::connection();

        return $c && in_array($c->status, ['demo', 'live'], true) ? $c : null;
    }

    public static function log(string $direction, string $action, string $status, string $detail = '', int $items = 0): ChannelSyncLog
    {
        return ChannelSyncLog::create(['direction' => $direction, 'action' => $action, 'status' => $status, 'detail' => Str::limit($detail, 900), 'items' => $items]);
    }

    /** One row per room type and night: how many rooms are left and the price. */
    public static function inventory(?RoomType $only = null, ?Carbon $from = null, int $days = 60): array
    {
        $from ??= today();
        $rows = [];
        $types = $only ? collect([$only]) : RoomType::query()->where('active', true)->orderBy('sort')->get();
        foreach ($types as $type) {
            for ($i = 0; $i < $days; $i++) {
                $night = $from->copy()->addDays($i);
                $rows[] = [
                    'room_type_id' => $type->id, 'room_code' => $type->channel_code ?: $type->slug, 'date' => $night->toDateString(),
                    'available' => Availability::countFor($type, $night, $night->copy()->addDay()),
                    'rate' => Pricing::nightlyRate($type, $night), 'currency' => 'INR',
                ];
            }
        }

        return $rows;
    }

    /** Called after a booking changes. Never throws: a channel problem must not stop a booking. */
    public static function touch(Reservation $res): void
    {
        try {
            if ($res->roomType) {
                self::touchType($res->roomType, Carbon::parse($res->check_in), Carbon::parse($res->check_out)->subDay());
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function touchType(?RoomType $type, ?Carbon $from = null, ?Carbon $to = null): void
    {
        $c = self::active();
        if (! $c || ! $c->auto_push || ! $type) {
            return;
        }
        try {
            $from = ($from && $from->gte(today())) ? $from->copy() : today();
            $days = $to ? max(1, (int) $from->diffInDays($to) + 1) : 60;
            self::push($c, self::inventory($type, $from, min($days, 365)));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Send inventory. Returns [status, detail]. */
    public static function push(ChannelConnection $c, array $rows): array
    {
        $n = count($rows);
        if ($c->status === 'demo' || $c->provider === 'demo') {
            $sold = collect($rows)->where('available', 0)->count();
            $res = ['skipped', "Demo mode, nothing sent. Would send $n room-night(s) ($sold sold out)."];
        } elseif ($c->provider !== 'custom_http') {
            $res = ['failed', 'No adapter is written for '.($c->provider).' yet. Use the demo or custom HTTP provider until the vendor is chosen.'];
        } else {
            $k = $c->creds();
            if (empty($k['endpoint'])) {
                $res = ['failed', 'No endpoint is saved for this connection.'];
            } else {
                try {
                    $r = Http::timeout(25)->withToken($k['api_key'] ?? '')->acceptJson()->post($k['endpoint'], [
                        'property_id' => $c->property_id, 'hotel' => Tenant::hotel()?->slug, 'sent_at' => now()->toIso8601String(), 'inventory' => $rows,
                    ]);
                    $res = $r->successful() ? ['ok', "Sent $n room-night(s)."] : ['failed', 'HTTP '.$r->status().': '.Str::limit($r->body(), 300)];
                } catch (\Throwable $e) {
                    $res = ['failed', 'Could not reach the endpoint: '.$e->getMessage()];
                }
            }
        }
        if ($res[0] === 'ok') {
            $c->update(['last_push_at' => now()]);
        }
        self::log('push', 'availability', $res[0], $res[1], $n);

        return $res;
    }

    public static function pushAll(): array
    {
        $c = self::active();
        if (! $c) {
            return ['skipped', 'The channel link is switched off.'];
        }

        return self::push($c, self::inventory(null, today(), 90));
    }

    /** The guest record used for bookings that arrive without guest details. */
    public static function channelGuest(string $channel): Guest
    {
        return Guest::query()->firstOrCreate(['name' => $channel.' guest', 'phone' => null], ['nationality' => 'Indian']);
    }

    /**
     * Accept one booking message from a channel.
     * $b: action (new|modified|cancelled), reference, channel, room_code or room_type_id, check_in, check_out,
     *     adults, children, guest_name, phone, email, amount (as the channel states it, kept in the notes).
     * Safe to send twice: the channel's reference identifies the booking.
     */
    public static function importBooking(array $b): array
    {
        $action = $b['action'] ?? 'new';
        $ref = trim((string) ($b['reference'] ?? ''));
        if ($ref === '' || ! in_array($action, ['new', 'modified', 'cancelled'], true)) {
            throw new RuntimeException('A booking message needs a reference and an action of new, modified or cancelled.');
        }
        $channel = trim((string) ($b['channel'] ?? 'OTA')) ?: 'OTA';
        $existing = Reservation::query()->where('ota_reference', $ref)->where('ota_name', $channel)->first();

        if ($action === 'cancelled') {
            if (! $existing) {
                return ['ignored', 'No booking with that reference.'];
            }
            if ($existing->status === 'cancelled') {
                return ['ignored', 'Already cancelled.'];
            }
            BookingService::cancel($existing, 'Cancelled on '.$channel);

            return ['cancelled', $existing->reference];
        }

        if ($existing && $existing->status === 'cancelled') {
            return ['ignored', 'That booking was cancelled; send it as new with a different reference to rebook.'];
        }

        $type = ! empty($b['room_type_id']) ? RoomType::query()->find($b['room_type_id'])
            : RoomType::query()->where(fn ($q) => $q->where('channel_code', $b['room_code'] ?? '-')->orWhere('slug', $b['room_code'] ?? '-'))->first();
        if (! $type) {
            throw new RuntimeException('Unknown room code "'.($b['room_code'] ?? '').'". Set the channel code on the room type.');
        }
        $from = Carbon::parse($b['check_in']);
        $to = Carbon::parse($b['check_out']);

        if ($existing) {
            if ($existing->check_in->toDateString() === $from->toDateString() && $existing->check_out->toDateString() === $to->toDateString() && $existing->room_type_id === $type->id) {
                return ['ignored', 'No change.'];
            }
            BookingService::reschedule($existing, $from, $to, null, $type->id);

            return ['updated', $existing->reference];
        }

        $over = Availability::countFor($type, $from, $to) < 1;
        $res = BookingService::create([
            'room_type_id' => $type->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(),
            'adults' => max(1, (int) ($b['adults'] ?? 2)), 'children' => (int) ($b['children'] ?? 0),
            'guest_id' => empty($b['guest_name']) ? self::channelGuest($channel)->id : null, 'name' => $b['guest_name'] ?? null,
            'phone' => $b['phone'] ?? null, 'email' => $b['email'] ?? null, 'source' => 'ota', 'ota_name' => $channel, 'ota_reference' => $ref,
            'status' => 'confirmed', 'allow_overbook' => true,
            'notes' => 'From '.$channel.($b['amount'] ?? null ? '. Channel amount: Rs '.$b['amount'].' (our rate card was used for the bill, check GST)' : ''),
        ]);
        if ($over) {
            Activity::notify('OVERBOOKED: '.$res->reference, $channel.' sent a booking for '.$type->name.' on '.$from->format('d M').' but no room is free. Move or re-sell it today.', '/admin/reservations/'.$res->id, 'manager');
        }

        return [$over ? 'overbooked' : 'created', $res->reference];
    }

    /** Handles one message or a list, logging each. Returns a summary for the webhook reply. */
    public static function receive(array $payload): array
    {
        $list = isset($payload['bookings']) && is_array($payload['bookings']) ? $payload['bookings'] : [$payload];
        $out = [];
        foreach ($list as $b) {
            try {
                [$status, $detail] = self::importBooking(is_array($b) ? $b : []);
                self::log('pull', 'booking_'.($b['action'] ?? 'new'), $status === 'ignored' ? 'skipped' : 'ok', ($b['channel'] ?? 'OTA').' '.($b['reference'] ?? '').': '.$status.' '.$detail, 1);
                $out[] = ['reference' => $b['reference'] ?? null, 'result' => $status, 'detail' => $detail];
            } catch (\Throwable $e) {
                self::log('pull', 'booking_'.($b['action'] ?? 'new'), 'failed', ($b['channel'] ?? 'OTA').' '.($b['reference'] ?? '').': '.$e->getMessage(), 1);
                $out[] = ['reference' => $b['reference'] ?? null, 'result' => 'failed', 'detail' => $e->getMessage()];
            }
        }

        return $out;
    }
}
