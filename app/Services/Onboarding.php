<?php

namespace App\Services;

use App\Models\OnboardingTask;
use App\Models\Room;
use App\Models\User;
use App\Support\Tenant;

/** The go-live checklist for a hotel. Some steps tick themselves when the system can see they are done. */
class Onboarding
{
    /** key => [title, what to do, can the system tell?] */
    public const TASKS = [
        'profile' => ['Hotel profile complete', 'Name, address, phone, email and GSTIN in Hotel setup.', true],
        'policy' => ['Cancellation policy written', 'Shown to guests when they book.', true],
        'rooms' => ['Room types and rooms added', 'Every room with its number, floor and rate.', true],
        'rates' => ['Seasons, taxes and extras checked', 'Festival and weekend prices; confirm the GST slabs and SAC codes with the hotel\'s CA.', false],
        'staff' => ['Staff logins created', 'One login per person, each with the right role.', true],
        'payments' => ['Online payments connected', 'Razorpay keys in the settings file. Without them the site takes pay-at-hotel bookings only.', true],
        'email' => ['Email sending connected', 'SMTP details in the settings file so confirmations reach guests.', true],
        'whatsapp' => ['WhatsApp messages connected', 'WhatsApp Cloud keys, or keep using the click-to-send link.', true],
        'channels' => ['OTA calendars or channel link set up', 'iCal links or the channel manager.', true],
        'test_booking' => ['Test booking made end to end', 'Book, pay, check in, post a charge, check out, issue the invoice.', false],
        'demo_cleared' => ['Demo data removed', 'Delete sample bookings and guests before the first real guest.', false],
        'training' => ['Staff trained', 'Front desk, housekeeping and kitchen have each used their screen.', false],
        'backup' => ['Daily database backup running', 'Hosting backup or a scheduled dump, restore tested once.', false],
    ];

    public static function seed(): void
    {
        $i = 0;
        foreach (self::TASKS as $key => [$title]) {
            OnboardingTask::firstOrCreate(['key' => $key], ['title' => $title, 'sort' => $i++]);
        }
    }

    /** Is this step done, as far as the system can tell? */
    public static function detect(string $key): ?bool
    {
        $h = Tenant::hotel();

        return match ($key) {
            'profile' => (bool) ($h && $h->name && $h->address && $h->phone && $h->email && $h->gstin),
            'policy' => (bool) ($h && trim((string) $h->cancellation_policy) !== ''),
            'rooms' => Room::query()->exists(),
            'staff' => User::query()->where('hotel_id', Tenant::id())->where('active', true)->count() >= 2,
            'payments' => \App\Services\PaymentGateway::available(),
            'email' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'whatsapp' => config('services.whatsapp.driver') !== 'log' && ! empty(config('services.whatsapp.token')),
            'channels' => (bool) (ChannelManager::active() || \App\Models\IcalFeed::query()->whereNotNull('import_url')->exists()),
            default => null,
        };
    }

    /** Tick every step the system can confirm. A ticked step is never un-ticked here. */
    public static function refresh(): int
    {
        self::seed();
        $n = 0;
        foreach (OnboardingTask::query()->where('done', false)->get() as $t) {
            if (self::detect($t->key) === true) {
                $t->update(['done' => true, 'done_at' => now()]);
                $n++;
            }
        }

        return $n;
    }

    /** @return array{done:int,total:int,percent:int} */
    public static function progress(): array
    {
        $total = OnboardingTask::query()->count();
        $done = OnboardingTask::query()->where('done', true)->count();

        return ['done' => $done, 'total' => $total, 'percent' => $total ? (int) round($done / $total * 100) : 0];
    }
}
