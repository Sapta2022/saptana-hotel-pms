<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\InvoiceService;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use RuntimeException;

class BillingController extends Controller
{
    public function index(Request $r)
    {
        $q = Invoice::query()->with('reservation')->orderByDesc('id');
        if ($s = trim((string) $r->input('q'))) {
            $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhere('bill_to_name', 'like', "%$s%")->orWhere('bill_to_gstin', 'like', "%$s%"));
        }
        if ($r->filled('from')) {
            $q->where('issued_on', '>=', $r->input('from'));
        }
        if ($r->filled('to')) {
            $q->where('issued_on', '<=', $r->input('to'));
        }
        $sum = (clone $q)->where('status', 'issued')->reorder();

        return view('admin.billing.index', [
            'rows' => $q->paginate(25)->withQueryString(),
            'totalTaxable' => (float) $sum->sum('taxable_total'), 'totalTax' => (float) (clone $sum)->sum('tax_total'), 'totalGrand' => (float) (clone $sum)->sum('grand_total'),
        ]);
    }

    public function payments(Request $r)
    {
        $q = Payment::query()->with('reservation.guest')->where('status', 'paid')->orderByDesc('id');
        if ($r->filled('method')) {
            $q->where('method', $r->input('method'));
        }
        if ($r->filled('from')) {
            $q->whereDate('paid_at', '>=', $r->input('from'));
        }
        if ($r->filled('to')) {
            $q->whereDate('paid_at', '<=', $r->input('to'));
        }
        $total = (float) (clone $q)->reorder()->where('type', '!=', 'refund')->sum('amount') - (float) (clone $q)->reorder()->where('type', 'refund')->sum('amount');

        return view('admin.billing.payments', ['rows' => $q->paginate(25)->withQueryString(), 'total' => $total]);
    }

    /** Staff records money taken at the desk (cash, UPI, card, bank transfer) or a refund. */
    public function recordPayment(Request $r, Reservation $reservation)
    {
        $d = $r->validate([
            'amount' => 'required|numeric|min:0.01', 'method' => 'required|in:cash,upi,card,bank,cheque,other',
            'type' => 'required|in:payment,advance,refund', 'reference' => 'nullable|string|max:80', 'note' => 'nullable|string|max:300',
        ]);
        if ($d['type'] === 'refund' && $d['amount'] > $reservation->paid()) {
            return back()->with('err', 'A refund cannot be more than the money received.');
        }
        $p = Payment::create($d + [
            'reservation_id' => $reservation->id, 'status' => 'paid', 'paid_at' => now(), 'user_id' => auth()->id(),
            'cash_shift_id' => \App\Support\CashDesk::currentShiftId(),
        ]);
        Activity::log('payment.recorded', $p, ucfirst($d['type']).' '.\App\Support\Money::inr($d['amount']).' by '.$d['method'].' for '.$reservation->reference);
        if ($d['type'] !== 'refund' && $reservation->status === 'pending') {
            $reservation->update(['status' => 'confirmed']);
        }

        return back()->with('ok', 'Payment recorded.');
    }

    public function issueInvoice(Request $r, Reservation $reservation)
    {
        $d = $r->validate(['bill_to_name' => 'nullable|string|max:150', 'bill_to_gstin' => 'nullable|string|max:20', 'bill_to_address' => 'nullable|string|max:250']);
        try {
            $inv = InvoiceService::issue($reservation, null, 1, array_filter([
                'name' => $d['bill_to_name'] ?? null, 'gstin' => $d['bill_to_gstin'] ?? null, 'address' => $d['bill_to_address'] ?? null,
            ]));
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.invoices.show', $inv)->with('ok', 'Invoice '.$inv->number.' issued.');
    }

    public function showInvoice(Invoice $invoice)
    {
        $invoice->load(['reservation.guest', 'reservation.payments']);

        return view('admin.billing.invoice', ['inv' => $invoice, 'layout' => 'layouts.admin', 'signed' => URL::signedRoute('invoice.public', $invoice)]);
    }

    /** Link a guest can open without signing in; it cannot be guessed or edited. */
    public function publicInvoice(Invoice $invoice)
    {
        $invoice->load(['reservation.guest', 'reservation.payments']);

        return view('admin.billing.invoice', ['inv' => $invoice, 'layout' => 'layouts.public', 'signed' => null]);
    }

    public function voidInvoice(Request $r, Invoice $invoice)
    {
        $d = $r->validate(['reason' => 'required|string|max:200']);
        InvoiceService::void($invoice, $d['reason']);

        return back()->with('ok', 'Invoice voided. The number stays on record.');
    }
}
