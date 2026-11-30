<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Reservation;
use App\Services\Messenger;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function index(Request $r)
    {
        $q = MessageLog::query()->with('reservation')->orderByDesc('id');
        if ($r->filled('channel')) {
            $q->where('channel', $r->input('channel'));
        }
        if ($r->filled('status')) {
            $q->where('status', $r->input('status'));
        }

        return view('admin.messages.index', [
            'rows' => $q->paginate(30)->withQueryString(),
            'whatsappLive' => config('services.whatsapp.driver') === 'cloud',
            'mailer' => config('mail.default'),
        ]);
    }

    /** Send one template to this booking's guest now. */
    public function send(Request $r, Reservation $reservation)
    {
        $d = $r->validate(['template' => 'required|in:'.implode(',', array_keys(Messenger::KEYS))]);
        $extra = [];
        if ($d['template'] === 'invoice') {
            $inv = $reservation->invoices()->where('status', 'issued')->latest('id')->first();
            if (! $inv) {
                return back()->with('err', 'Issue an invoice first.');
            }
            $extra = ['invoice_no' => $inv->number, 'amount' => \App\Support\Money::inr($inv->grand_total)];
        }
        $logs = Messenger::send($d['template'], $reservation, $extra);

        return back()->with($logs ? 'ok' : 'err', $logs ? count($logs).' message(s) processed - see Messages for status.' : 'No message sent: the guest has no email or phone, or the template is switched off.');
    }

    /** Opens the rendered template in WhatsApp (wa.me link). Works today with no API. */
    public function whatsapp(Request $r, Reservation $reservation, string $template)
    {
        abort_unless(isset(Messenger::KEYS[$template]), 404);
        $tpl = MessageTemplate::query()->where('key', $template)->where('channel', 'whatsapp')->firstOrFail();
        $extra = [];
        if ($template === 'invoice' && ($inv = $reservation->invoices()->where('status', 'issued')->latest('id')->first())) {
            $extra = ['invoice_no' => $inv->number, 'amount' => \App\Support\Money::inr($inv->grand_total)];
        }
        $text = Messenger::render($tpl->body, Messenger::variables($reservation->load('guest'), $extra));
        $link = Messenger::waLink($reservation->guest?->phone, $text);
        abort_unless($link, 404, 'This guest has no phone number.');
        Messenger::deliver('whatsapp', $reservation->guest->phone, null, $text, $template.' (wa.me)', $reservation);

        return redirect()->away($link);
    }
}
