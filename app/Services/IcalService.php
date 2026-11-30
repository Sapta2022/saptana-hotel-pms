<?php

namespace App\Services;

use App\Models\IcalFeed;
use App\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * iCal (.ics) calendar sync for OTAs and listing sites that offer a calendar link instead of an API.
 *
 * Export: a public link per room type that lists the nights when that type is sold out.
 * Import: each event in the channel's calendar becomes a booking that uses one room of the type.
 * iCal carries dates only (no guest name, no price), and a calendar is per listing, so it suits a type with
 * one or a few rooms. For many rooms per type use a channel manager (ChannelManager).
 */
class IcalService
{
    /** Events we wrote carry this marker so that we never import our own blocks back (a loop). */
    public const MARK = '@saptana-pms';

    public static function parse(string $text): array
    {
        $text = preg_replace("/\r?\n[ \t]/", '', $text); // unfold long lines
        $events = [];
        foreach (preg_split('/\r?\n/', $text) as $line) {
            $line = trim($line);
            if ($line === 'BEGIN:VEVENT') {
                $e = ['uid' => null, 'start' => null, 'end' => null, 'summary' => '', 'cancelled' => false];
            } elseif ($line === 'END:VEVENT' && isset($e)) {
                if ($e['uid'] && $e['start']) {
                    $e['end'] ??= Carbon::parse($e['start'])->addDay()->toDateString();
                    $events[] = $e;
                }
                unset($e);
            } elseif (isset($e) && str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $name = strtoupper(explode(';', $k)[0]);
                match ($name) {
                    'UID' => $e['uid'] = $v,
                    'SUMMARY' => $e['summary'] = $v,
                    'STATUS' => $e['cancelled'] = strtoupper($v) === 'CANCELLED',
                    'DTSTART' => $e['start'] = self::day($v),
                    'DTEND' => $e['end'] = self::day($v),
                    default => null,
                };
            }
        }

        return $events;
    }

    private static function day(string $v): ?string
    {
        return preg_match('/^(\d{4})(\d{2})(\d{2})/', trim($v), $m) ? "$m[1]-$m[2]-$m[3]" : null;
    }

    private static function esc(string $s): string
    {
        return str_replace(["\\", ';', ',', "\n"], ["\\\\", '\;', '\,', '\n'], $s);
    }

    /** The ICS text for a feed: sold-out ranges over the next 365 days. */
    public static function export(IcalFeed $feed): string
    {
        $type = $feed->roomType;
        $ranges = [];
        $open = null;
        for ($i = 0; $i < 365; $i++) {
            $d = today()->addDays($i);
            $sold = Availability::countFor($type, $d, $d->copy()->addDay()) < 1;
            if ($sold && ! $open) {
                $open = $d->copy();
            }
            if ((! $sold || $i === 364) && $open) {
                $ranges[] = [$open, $sold ? $d->copy()->addDay() : $d->copy()];
                $open = null;
            }
        }

        $out = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Saptana PMS//".self::esc($type->name)."//EN", "CALSCALE:GREGORIAN", "METHOD:PUBLISH", 'X-WR-CALNAME:'.self::esc($type->name)];
        foreach ($ranges as [$from, $to]) {
            array_push($out, 'BEGIN:VEVENT', 'UID:so-'.$feed->room_type_id.'-'.$from->format('Ymd').self::MARK, 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
                'DTSTART;VALUE=DATE:'.$from->format('Ymd'), 'DTEND;VALUE=DATE:'.$to->format('Ymd'), 'SUMMARY:Not available', 'TRANSP:OPAQUE', 'END:VEVENT');
        }
        $out[] = 'END:VCALENDAR';

        return implode("\r\n", $out)."\r\n";
    }

    /** Pull a channel's calendar. $body lets tests and the "paste" fallback skip the download. */
    public static function import(IcalFeed $feed, ?string $body = null): array
    {
        $stat = ['added' => 0, 'updated' => 0, 'cancelled' => 0, 'overbooked' => 0, 'skipped' => 0];
        try {
            if ($body === null) {
                if (! $feed->import_url) {
                    throw new RuntimeException('No calendar link saved for this channel.');
                }
                $r = Http::timeout(25)->accept('text/calendar')->get($feed->import_url);
                if (! $r->successful()) {
                    throw new RuntimeException('The channel answered HTTP '.$r->status().'.');
                }
                $body = $r->body();
            }
            if (! str_contains($body, 'BEGIN:VCALENDAR')) {
                throw new RuntimeException('That is not a calendar file.');
            }
            $type = $feed->roomType;
            $tag = 'ical:'.$feed->id.':';
            $seen = [];
            $guest = ChannelManager::channelGuest($feed->channel_name);

            foreach (self::parse($body) as $e) {
                if (str_contains($e['uid'], self::MARK)) {
                    $stat['skipped']++; // our own block coming back through another channel
                    continue;
                }
                if ($e['cancelled'] || $e['end'] <= today()->toDateString() || $e['end'] <= $e['start']) {
                    continue;
                }
                $ref = $tag.$e['uid'];
                $seen[] = $ref;
                $from = Carbon::parse(max($e['start'], today()->toDateString()));
                $to = Carbon::parse($e['end']);
                $res = Reservation::query()->where('ota_reference', $ref)->first();

                if ($res) {
                    if ($res->status === 'confirmed' && ($res->check_in->toDateString() !== $e['start'] || $res->check_out->toDateString() !== $e['end'])) {
                        try {
                            BookingService::reschedule($res, Carbon::parse($e['start']), $to);
                            $stat['updated']++;
                        } catch (RuntimeException) {
                            $stat['overbooked']++; // dates moved onto a night that is full: leave it and tell the manager below
                        }
                    }
                    continue;
                }
                $over = Availability::countFor($type, $from, $to) < 1;
                $made = BookingService::create([
                    'room_type_id' => $type->id, 'check_in' => $from->toDateString(), 'check_out' => $to->toDateString(), 'adults' => 2, 'guest_id' => $guest->id,
                    'source' => 'ota', 'ota_name' => $feed->channel_name, 'ota_reference' => $ref, 'status' => 'confirmed', 'allow_overbook' => true,
                    'notes' => 'Imported from the '.$feed->channel_name.' calendar. The channel shares dates only; the price is the rate card, not what the guest paid.',
                ]);
                $stat['added']++;
                if ($over) {
                    $stat['overbooked']++;
                    \App\Support\Activity::notify('OVERBOOKED: '.$made->reference, $feed->channel_name.' sold '.$type->name.' on '.$from->format('d M').' but no room is free. Re-sell or move it today.', '/admin/reservations/'.$made->id, 'manager');
                }
            }

            // Bookings that vanished from the channel calendar were cancelled there.
            Reservation::query()->where('ota_reference', 'like', $tag.'%')->where('status', 'confirmed')->whereNotIn('ota_reference', $seen ?: ['-'])->get()
                ->each(function ($r) use (&$stat) {
                    BookingService::cancel($r, 'Removed from the channel calendar');
                    $stat['cancelled']++;
                });

            $note = "added {$stat['added']}, changed {$stat['updated']}, cancelled {$stat['cancelled']}".($stat['overbooked'] ? ", OVERBOOKED {$stat['overbooked']}" : '');
            $feed->update(['last_synced_at' => now(), 'last_status' => 'OK: '.$note]);
            ChannelManager::log('pull', 'ical_import', $stat['overbooked'] ? 'failed' : 'ok', $feed->channel_name.' / '.$type->name.': '.$note, $stat['added'] + $stat['updated'] + $stat['cancelled']);
        } catch (\Throwable $e) {
            $feed->update(['last_synced_at' => now(), 'last_status' => 'Failed: '.$e->getMessage()]);
            ChannelManager::log('pull', 'ical_import', 'failed', $feed->channel_name.': '.$e->getMessage());
            $stat['error'] = $e->getMessage();
        }

        return $stat;
    }

    public static function syncAll(): array
    {
        $tot = ['feeds' => 0, 'errors' => 0];
        IcalFeed::query()->where('active', true)->whereNotNull('import_url')->where('import_url', '!=', '')->get()->each(function ($f) use (&$tot) {
            $s = self::import($f);
            $tot['feeds']++;
            $tot['errors'] += isset($s['error']) ? 1 : 0;
        });

        return $tot;
    }
}
