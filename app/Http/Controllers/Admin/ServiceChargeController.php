<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\ServiceItem;
use App\Services\FolioService;
use Illuminate\Http\Request;
use RuntimeException;

/** Quick posting of minibar, laundry, spa and transport to an in-house guest's room bill. */
class ServiceChargeController extends Controller
{
    public function index(Request $r)
    {
        return view('admin.services.index', [
            'inHouse' => Reservation::query()->with(['guest', 'room'])->where('status', 'checked_in')->whereNotNull('room_id')->get()->sortBy(fn ($x) => $x->room->number),
            'items' => ServiceItem::query()->where('active', true)->orderBy('category')->orderBy('name')->get()->groupBy('category'),
            'room' => $r->input('reservation'),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['reservation_id' => 'required|integer', 'qty' => 'required|array', 'qty.*' => 'nullable|integer|min:0|max:99', 'split_no' => 'nullable|integer|min:1|max:5']);
        $res = Reservation::query()->findOrFail($d['reservation_id']);
        $items = ServiceItem::query()->whereIn('id', array_keys($d['qty']))->get()->keyBy('id');
        $posted = 0;
        $total = 0.0;
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($d, $res, $items, &$posted, &$total) {
                foreach ($d['qty'] as $id => $qty) {
                    $qty = (int) $qty;
                    if ($qty < 1 || ! ($it = $items[$id] ?? null) || ! $it->active) {
                        continue;
                    }
                    $f = FolioService::post($res, ['category' => $it->category, 'description' => $it->name, 'quantity' => $qty, 'unit_price' => $it->price,
                        'tax_rate' => $it->gst_rate, 'split_no' => $d['split_no'] ?? 1]);
                    $posted++;
                    $total += (float) $f->total;
                }
                if (! $posted) {
                    throw new RuntimeException('Pick at least one item.');
                }
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.services.index')->with('ok', $posted.' charge(s) posted to room '.$res->room?->number.' ('.\App\Support\Money::inr($total).').');
    }
}
