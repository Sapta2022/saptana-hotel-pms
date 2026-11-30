<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\FolioItem;
use App\Models\Reservation;
use App\Services\FolioService;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use RuntimeException;

class FolioController extends Controller
{
    public function show(Reservation $reservation)
    {
        $reservation->load(['guest', 'roomType', 'room', 'addons', 'company']);

        return view('admin.folio.show', [
            'r' => $reservation,
            'items' => $reservation->folioItems()->orderBy('posted_on')->orderBy('id')->get(),
            'splits' => FolioService::splits($reservation),
            'businessDate' => FolioService::businessDate(),
            'invoices' => $reservation->invoices()->orderBy('split_no')->get(),
            'companies' => Company::query()->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function post(Request $request, Reservation $reservation)
    {
        $d = $request->validate([
            'category' => 'required|in:'.implode(',', array_keys(config('hotel.folio_categories'))), 'description' => 'required|string|max:150',
            'quantity' => 'required|integer|min:1|max:999', 'unit_price' => 'required|numeric|min:0', 'tax_rate' => 'nullable|numeric|min:0|max:28',
            'split_no' => 'nullable|integer|min:1|max:5',
        ]);
        try {
            FolioService::post($reservation, $d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Charge posted.');
    }

    public function void(Request $request, FolioItem $item)
    {
        $d = $request->validate(['reason' => 'required|string|max:200']);
        try {
            FolioService::void($item, $d['reason']);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Charge voided. It stays on record.');
    }

    /** Move one charge to another bill (split billing). */
    public function move(Request $request, FolioItem $item)
    {
        $d = $request->validate(['split_no' => 'required|integer|min:1|max:5']);
        if ($item->invoice_id) {
            return back()->with('err', 'This charge is already invoiced.');
        }
        $item->update(['split_no' => $d['split_no']]);

        return back()->with('ok', 'Charge moved to bill '.$d['split_no'].'.');
    }

    /** Choose which bill carries the room and add-ons. */
    public function roomSplit(Request $request, Reservation $reservation)
    {
        $d = $request->validate(['room_split_no' => 'required|integer|min:1|max:5']);
        if ($reservation->invoices()->where('status', 'issued')->exists()) {
            return back()->with('err', 'Void the issued invoices before changing the room bill.');
        }
        $reservation->update(['room_split_no' => $d['room_split_no']]);

        return back()->with('ok', 'Room charges now sit on bill '.$d['room_split_no'].'.');
    }

    public function invoice(Request $request, Reservation $reservation, int $split)
    {
        $d = $request->validate(['bill_to_name' => 'nullable|string|max:150', 'bill_to_gstin' => 'nullable|string|max:20', 'company_id' => 'nullable|integer']);
        try {
            $lines = FolioService::linesForSplit($reservation, $split);
            $inv = InvoiceService::issue($reservation, $lines, $split, array_filter([
                'name' => $d['bill_to_name'] ?? null, 'gstin' => $d['bill_to_gstin'] ?? null, 'company_id' => $d['company_id'] ?? null,
            ]));
            FolioItem::query()->whereIn('id', collect($lines)->pluck('folio_item_id')->filter())->update(['invoice_id' => $inv->id]);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.invoices.show', $inv)->with('ok', 'Invoice '.$inv->number.' issued for bill '.$split.'.');
    }
}
