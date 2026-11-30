<?php

namespace App\Services;

use App\Models\Hotel;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Reservation;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends guest messages from editable templates and records every one in message_logs.
 * Email goes through Laravel's mailer. WhatsApp has two drivers:
 *   log   - nothing leaves the server; the text is stored and staff can open it in WhatsApp with one click (default)
 *   cloud - WhatsApp Cloud API. Needs a verified business number and Meta-approved templates, so it is untested here.
 */
class Messenger
{
    public const KEYS = [
        'booking_confirmation' => 'Booking confirmation',
        'payment_receipt' => 'Payment receipt',
        'reminder' => 'Arrival reminder (day before)',
        'cancellation' => 'Cancellation',
        'invoice' => 'Invoice / bill ready',
        'thank_you' => 'Thank you after checkout',
    ];

    public static function variables(Reservation $res, array $extra = []): array
    {
        $res->loadMissing(['guest', 'roomType']);
        $h = Tenant::hotel();

        return $extra + [
            'guest_name' => $res->guest?->name ?? 'Guest',
            'hotel' => $h?->name, 'hotel_phone' => $h?->phone, 'hotel_address' => trim($h?->address.' '.$h?->city),
            'reference' => $res->reference, 'room_type' => $res->roomType?->name,
            'check_in' => $res->check_in->format('D d M Y'), 'check_out' => $res->check_out->format('D d M Y'),
            'checkin_time' => $h?->checkin_time, 'checkout_time' => $h?->checkout_time,
            'total' => Money::inr($res->total_amount), 'balance' => Money::inr($res->balance()),
            'link' => url('/my-booking'),
        ];
    }

    public static function render(string $text, array $vars): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($vars[$m[1]] ?? $m[0]), $text);
    }

    /** Send a template on every active channel the guest can be reached on. */
    public static function send(string $key, Reservation $res, array $extra = []): array
    {
        $res->loadMissing('guest');
        $vars = self::variables($res, $extra);
        $logs = [];
        foreach (MessageTemplate::query()->where('key', $key)->where('active', true)->get() as $tpl) {
            $to = $tpl->channel === 'email' ? $res->guest?->email : $res->guest?->phone;
            if (! $to) {
                continue;
            }
            $logs[] = self::deliver($tpl->channel, $to, self::render($tpl->subject ?? '', $vars), self::render($tpl->body, $vars), $key, $res);
        }

        return $logs;
    }

    public static function deliver(string $channel, string $to, ?string $subject, string $body, ?string $template = null, ?Reservation $res = null): MessageLog
    {
        $log = MessageLog::create([
            'reservation_id' => $res?->id, 'guest_id' => $res?->guest_id, 'channel' => $channel, 'template' => $template,
            'to' => $to, 'subject' => $subject, 'body' => $body, 'status' => 'queued',
        ]);
        try {
            if ($channel === 'email') {
                $driver = config('mail.default');
                Mail::raw($body, fn ($m) => $m->to($to)->subject($subject ?: (Tenant::hotel()?->name ?? 'Hotel')));
                $log->update(['status' => in_array($driver, ['log', 'array'], true) ? 'logged' : 'sent', 'sent_at' => now()]);
            } elseif ($channel === 'whatsapp' && config('services.whatsapp.driver') === 'cloud') {
                $r = Http::withToken(config('services.whatsapp.token'))->post(
                    'https://graph.facebook.com/v19.0/'.config('services.whatsapp.phone_number_id').'/messages',
                    ['messaging_product' => 'whatsapp', 'to' => preg_replace('/\D/', '', $to), 'type' => 'text', 'text' => ['body' => $body]]
                );
                $r->successful() ? $log->update(['status' => 'sent', 'sent_at' => now()]) : $log->update(['status' => 'failed', 'error' => substr($r->body(), 0, 250)]);
            } else {
                $log->update(['status' => 'logged', 'sent_at' => now()]);
            }
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 250)]);
        }

        return $log;
    }

    /** wa.me click-to-chat link: opens WhatsApp with the text typed in. Free, needs no API. */
    public static function waLink(?string $phone, string $text): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }

        return $digits ? 'https://wa.me/'.$digits.'?text='.rawurlencode($text) : null;
    }

    public static function seedDefaults(Hotel $hotel): void
    {
        Tenant::as($hotel->id, function () {
            $sig = "\n\n{hotel}\n{hotel_phone}";
            $defaults = [
                'booking_confirmation' => ['Your booking {reference} at {hotel}', "Dear {guest_name},\n\nThank you for booking with us. Your booking {reference} is confirmed.\n\n{room_type}\nCheck-in: {check_in} (from {checkin_time})\nCheck-out: {check_out} (by {checkout_time})\nTotal: {total}\nBalance to pay: {balance}\n\nManage your booking: {link}".$sig],
                'payment_receipt' => ['Payment received for {reference}', "Dear {guest_name},\n\nWe received {amount} for booking {reference}. Thank you.".$sig],
                'reminder' => ['See you tomorrow at {hotel}', "Dear {guest_name},\n\nWe look forward to welcoming you tomorrow ({check_in}). Check-in is from {checkin_time}. Booking {reference}.\nPlease carry a photo ID (a passport and visa for foreign guests).".$sig],
                'cancellation' => ['Booking {reference} cancelled', "Dear {guest_name},\n\nYour booking {reference} ({check_in} to {check_out}) has been cancelled. We hope to host you another time.".$sig],
                'invoice' => ['Your invoice from {hotel}', "Dear {guest_name},\n\nYour invoice {invoice_no} for {amount} is ready. Thank you for staying with us.".$sig],
                'thank_you' => ['Thank you for staying at {hotel}', "Dear {guest_name},\n\nThank you for choosing {hotel}. We hope you enjoyed your stay and would love to see you again. Book direct for our best rates: {link}".$sig],
            ];
            foreach ($defaults as $key => [$subject, $body]) {
                foreach (['email', 'whatsapp'] as $channel) {
                    MessageTemplate::firstOrCreate(['key' => $key, 'channel' => $channel], [
                        'subject' => $channel === 'email' ? $subject : null, 'body' => $body, 'active' => true,
                    ]);
                }
            }
        });
    }
}
