<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BanquetEvent;
use App\Models\BanquetHall;
use App\Services\BanquetService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

class BanquetController extends Controller
{
    public function index(Request $r)
    {
        $month = Carbon::parse(($r->input('month') ?: today()->format('Y-m')).'-01');
        $status = $r->input('status');
        $events = BanquetEvent::query()->with('hall')
            ->when($r->input('show', 'month') === 'month', fn ($q) => $q->whereBetween('event_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()]))
            ->when($r->input('show') === 'open', fn ($q) => $q->whereIn('status', ['enquiry', 'tentative', 'confirmed']))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('event_date')->orderBy('start_time')->get();

        return view('admin.banquet.index', ['events' => $events, 'month' => $month, 'show' => $r->input('show', 'month'), 'status' => $status,
            'halls' => BanquetHall::query()->where('active', true)->orderBy('name')->get()]);
    }

    public function create(Request $r)
    {
        return view('admin.banquet.form', ['e' => new BanquetEvent(['event_date' => $r->input('date', today()->addDays(14)->toDateString()), 'type' => 'wedding', 'start_time' => '18:00', 'end_time' => '23:00']),
            'halls' => BanquetHall::query()->where('active', true)->orderBy('name')->get(), 'extra' => []]);
    }

    private function rules(): array
    {
        return [
            'client_name' => 'required|string|max:120', 'client_phone' => 'nullable|string|max:30', 'client_email' => 'nullable|email|max:120', 'client_gstin' => 'nullable|string|max:20',
            'client_address' => 'nullable|string|max:200', 'hall_id' => 'nullable|integer', 'type' => 'required|in:'.implode(',', array_keys(config('hotel.banquet_types'))),
            'event_date' => 'required|date', 'start_time' => 'required|date_format:H:i', 'end_time' => 'required|date_format:H:i', 'guests' => 'required|integer|min:0|max:5000',
            'hall_rent' => 'required|numeric|min:0', 'plate_rate' => 'required|numeric|min:0', 'hall_gst' => 'nullable|numeric|min:0|max:40', 'food_gst' => 'nullable|numeric|min:0|max:40',
            'notes' => 'nullable|string|max:600', 'extra' => 'nullable|array', 'extra.*.description' => 'nullable|string|max:160', 'extra.*.quantity' => 'nullable|numeric|min:0',
            'extra.*.unit_price' => 'nullable|numeric|min:0', 'extra.*.gst_rate' => 'nullable|numeric|min:0|max:40',
        ];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules());
        try {
            $e = BanquetService::save(null, $d, $d['extra'] ?? []);
        } catch (RuntimeException $x) {
            return back()->withInput()->with('err', $x->getMessage());
        }

        return redirect()->route('admin.banquet.show', $e)->with('ok', 'Enquiry '.$e->number.' saved.');
    }

    public function show(BanquetEvent $event)
    {
        return view('admin.banquet.show', ['e' => $event->load(['hall', 'lines', 'payments.user']), 'lines' => BanquetService::lines($event)]);
    }

    public function edit(BanquetEvent $event)
    {
        return view('admin.banquet.form', ['e' => $event->load('lines'), 'halls' => BanquetHall::query()->where('active', true)->orderBy('name')->get(),
            'extra' => $event->lines->map(fn ($l) => ['description' => $l->description, 'quantity' => (float) $l->quantity, 'unit_price' => (float) $l->unit_price, 'gst_rate' => (float) $l->gst_rate])->all()]);
    }

    public function update(Request $r, BanquetEvent $event)
    {
        $d = $r->validate($this->rules());
        try {
            BanquetService::save($event, $d, $d['extra'] ?? []);
        } catch (RuntimeException $x) {
            return back()->withInput()->with('err', $x->getMessage());
        }

        return redirect()->route('admin.banquet.show', $event)->with('ok', 'Saved.');
    }

    public function status(BanquetEvent $event, string $to)
    {
        try {
            BanquetService::setStatus($event, $to);
        } catch (RuntimeException $x) {
            return back()->with('err', $x->getMessage());
        }

        return back()->with('ok', $event->number.' marked '.$to.'.');
    }

    public function pay(Request $r, BanquetEvent $event)
    {
        $d = $r->validate(['amount' => 'required|numeric|min:0.01', 'method' => 'required|in:cash,upi,card,bank,cheque', 'reference' => 'nullable|string|max:60', 'note' => 'nullable|string|max:200', 'refund' => 'nullable|boolean']);
        try {
            ! empty($d['refund']) ? BanquetService::refund($event, (float) $d['amount'], $d['method'], $d['note'] ?? null) : BanquetService::receive($event, (float) $d['amount'], $d['method'], $d['reference'] ?? null, $d['note'] ?? null);
        } catch (RuntimeException $x) {
            return back()->with('err', $x->getMessage());
        }

        return back()->with('ok', ! empty($d['refund']) ? 'Refund recorded.' : 'Payment recorded.');
    }

    public function invoice(BanquetEvent $event)
    {
        try {
            BanquetService::invoice($event);
        } catch (RuntimeException $x) {
            return back()->with('err', $x->getMessage());
        }

        return back()->with('ok', 'Invoice '.$event->fresh()->invoice_no.' issued.');
    }

    public function pdf(BanquetEvent $event)
    {
        return response(\App\Services\PdfDocuments::banquet($event), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', $event->invoice_no ?: $event->number).'.pdf"']);
    }
}
