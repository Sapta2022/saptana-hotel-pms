<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Services\StockService;
use Illuminate\Http\Request;
use RuntimeException;

class PurchaseController extends Controller
{
    public function index()
    {
        return view('admin.purchase.index', ['orders' => PurchaseOrder::query()->with('supplier')->latest('id')->limit(100)->get()]);
    }

    public function create(Request $r)
    {
        $items = StockItem::query()->where('active', true)->orderBy('name')->get();
        $prefill = $r->boolean('low') ? StockService::lowStock() : collect();

        return view('admin.purchase.create', ['suppliers' => Supplier::query()->where('active', true)->orderBy('name')->get(), 'items' => $items, 'prefill' => $prefill]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'supplier_id' => 'required|integer', 'order_date' => 'required|date', 'expected_on' => 'nullable|date', 'notes' => 'nullable|string|max:300',
            'lines' => 'required|array', 'lines.*.stock_item_id' => 'nullable|integer', 'lines.*.quantity' => 'nullable|numeric|min:0', 'lines.*.unit_cost' => 'nullable|numeric|min:0', 'lines.*.gst_rate' => 'nullable|numeric|min:0|max:40',
        ]);
        $lines = array_filter($d['lines'], fn ($l) => ! empty($l['stock_item_id']) && (float) ($l['quantity'] ?? 0) > 0);
        try {
            $po = StockService::createOrder($d, $lines);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.purchase.show', $po)->with('ok', $po->number.' raised.');
    }

    public function show(PurchaseOrder $order)
    {
        return view('admin.purchase.show', ['o' => $order->load(['supplier', 'lines'])]);
    }

    public function receive(PurchaseOrder $order)
    {
        try {
            StockService::receive($order);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', $order->number.' received. Stock is updated.');
    }

    public function cancel(PurchaseOrder $order)
    {
        try {
            StockService::cancelOrder($order);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', $order->number.' cancelled.');
    }
}
