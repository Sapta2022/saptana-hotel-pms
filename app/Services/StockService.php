<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\Supplier;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Store room: stock in and out, purchase orders, and items issued to departments. Every change leaves a movement line. */
class StockService
{
    /** Adds (plus) or removes (minus) stock and records why. Stock can never go below zero. */
    public static function move(StockItem $item, float $qty, string $type, array $meta = []): StockMovement
    {
        return DB::transaction(function () use ($item, $qty, $type, $meta) {
            $item = StockItem::query()->lockForUpdate()->findOrFail($item->id);
            $new = round((float) $item->qty + $qty, 2);
            if ($new < 0) {
                throw new RuntimeException('Only '.rtrim(rtrim((string) $item->qty, '0'), '.').' '.$item->unit.' of '.$item->name.' in stock.');
            }
            $upd = ['qty' => $new];
            if (($meta['unit_cost'] ?? null) !== null && $type === 'in') {
                $upd['last_cost'] = $meta['unit_cost'];
            }
            $item->update($upd);

            return StockMovement::create([
                'stock_item_id' => $item->id, 'type' => $type, 'qty' => $qty, 'balance_after' => $new, 'unit_cost' => $meta['unit_cost'] ?? null,
                'department_id' => $meta['department_id'] ?? null, 'supplier_id' => $meta['supplier_id'] ?? null,
                'reference' => $meta['reference'] ?? null, 'note' => $meta['note'] ?? null, 'user_id' => auth()->id(),
            ]);
        });
    }

    /** Items at or below their minimum level. */
    public static function lowStock()
    {
        return StockItem::query()->where('active', true)->where('min_level', '>', 0)->whereColumn('qty', '<=', 'min_level')->orderBy('name')->get();
    }

    /**
     * @param  array  $d  supplier_id, order_date, expected_on, notes
     * @param  array  $lines  each: stock_item_id, quantity, unit_cost, gst_rate
     */
    public static function createOrder(array $d, array $lines): PurchaseOrder
    {
        $lines = array_values(array_filter($lines, fn ($l) => (float) ($l['quantity'] ?? 0) > 0));
        if (! $lines) {
            throw new RuntimeException('Add at least one item with a quantity.');
        }
        $supplier = Supplier::query()->find($d['supplier_id'] ?? 0) ?? throw new RuntimeException('Choose a supplier.');

        return DB::transaction(function () use ($d, $lines, $supplier) {
            $seq = (int) PurchaseOrder::query()->lockForUpdate()->max('seq') + 1;
            $po = PurchaseOrder::create([
                'number' => 'PO-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), 'seq' => $seq, 'supplier_id' => $supplier->id, 'status' => 'ordered',
                'order_date' => $d['order_date'] ?? today()->toDateString(), 'expected_on' => $d['expected_on'] ?? null, 'notes' => $d['notes'] ?? null, 'created_by' => auth()->id(),
            ]);
            $sub = 0.0;
            $tax = 0.0;
            foreach ($lines as $l) {
                $item = StockItem::query()->findOrFail($l['stock_item_id']);
                $qty = round((float) $l['quantity'], 2);
                $cost = round((float) ($l['unit_cost'] ?? $item->last_cost), 2);
                $rate = (float) ($l['gst_rate'] ?? 18);
                $amount = round($qty * $cost, 2);
                PurchaseOrderLine::create(['purchase_order_id' => $po->id, 'stock_item_id' => $item->id, 'name' => $item->name, 'quantity' => $qty,
                    'unit_cost' => $cost, 'gst_rate' => $rate, 'total' => $amount]);
                $sub += $amount;
                $tax += Gst::tax($amount, $rate);
            }
            $po->update(['subtotal' => round($sub, 2), 'tax_total' => round($tax, 2), 'total' => round($sub + $tax, 2)]);
            Activity::log('purchase.created', $po, $po->number.' raised to '.$supplier->name);

            return $po;
        });
    }

    /** Goods arrived: every line goes into stock. */
    public static function receive(PurchaseOrder $po): void
    {
        if ($po->status !== 'ordered') {
            throw new RuntimeException($po->number.' is '.$po->status.' and cannot be received.');
        }
        DB::transaction(function () use ($po) {
            foreach ($po->lines()->get() as $l) {
                self::move(StockItem::query()->findOrFail($l->stock_item_id), (float) $l->quantity, 'in', [
                    'unit_cost' => $l->unit_cost, 'supplier_id' => $po->supplier_id, 'reference' => $po->number, 'note' => 'Goods received',
                ]);
            }
            $po->update(['status' => 'received', 'received_at' => now()]);
            Activity::log('purchase.received', $po, $po->number.' received into stock');
        });
    }

    public static function cancelOrder(PurchaseOrder $po): void
    {
        if ($po->status !== 'ordered') {
            throw new RuntimeException($po->number.' is '.$po->status.' and cannot be cancelled.');
        }
        $po->update(['status' => 'cancelled']);
        Activity::log('purchase.cancelled', $po, $po->number.' cancelled');
    }

    public static function request(array $d): StockRequest
    {
        $item = StockItem::query()->where('active', true)->find($d['stock_item_id'] ?? 0) ?? throw new RuntimeException('Choose an item.');
        $qty = round((float) ($d['quantity'] ?? 0), 2);
        if ($qty <= 0) {
            throw new RuntimeException('Enter how many you need.');
        }
        $u = auth()->user();
        $req = StockRequest::create(['stock_item_id' => $item->id, 'department_id' => $u?->department_id, 'quantity' => $qty, 'note' => $d['note'] ?? null, 'requested_by' => $u?->id]);
        Activity::notify('Stock request', ($u?->name ?? 'Someone').' needs '.$qty.' '.$item->unit.' of '.$item->name, '/admin/requests', 'store');
        Activity::log('stock.requested', $req, 'Requested '.$qty.' '.$item->unit.' '.$item->name);

        return $req;
    }

    /** The store hands the items over; stock goes down and the movement is charged to the requesting department. */
    public static function issue(StockRequest $req, ?float $qty = null): void
    {
        if ($req->status !== 'requested') {
            throw new RuntimeException('This request is already '.$req->status.'.');
        }
        $qty = $qty ?? (float) $req->quantity;
        DB::transaction(function () use ($req, $qty) {
            self::move($req->item()->firstOrFail(), -$qty, 'out', ['department_id' => $req->department_id, 'reference' => 'REQ-'.$req->id, 'note' => 'Issued on request']);
            $req->update(['status' => 'issued', 'quantity' => $qty, 'handled_by' => auth()->id(), 'handled_at' => now()]);
            if ($req->requested_by) {
                Activity::notify('Stock issued', $qty.' '.$req->item->unit.' of '.$req->item->name.' is ready', '/admin/requests', null, $req->requested_by);
            }
        });
    }

    public static function reject(StockRequest $req): void
    {
        if ($req->status !== 'requested') {
            throw new RuntimeException('This request is already '.$req->status.'.');
        }
        $req->update(['status' => 'rejected', 'handled_by' => auth()->id(), 'handled_at' => now()]);
        if ($req->requested_by) {
            Activity::notify('Stock request declined', $req->item->name, '/admin/requests', null, $req->requested_by);
        }
    }
}
