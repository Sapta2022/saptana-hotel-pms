<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\StockItem;
use App\Services\StockService;
use Illuminate\Http\Request;
use RuntimeException;

class StockController extends Controller
{
    public function index(Request $r)
    {
        $items = StockItem::query()->where('active', true)
            ->when($r->input('category'), fn ($q, $c) => $q->where('category', $c))
            ->when($r->boolean('low'), fn ($q) => $q->where('min_level', '>', 0)->whereColumn('qty', '<=', 'min_level'))
            ->when(trim((string) $r->input('q')), fn ($q, $s) => $q->where('name', 'like', '%'.$s.'%'))
            ->orderBy('category')->orderBy('name')->get();

        return view('admin.stock.index', ['items' => $items, 'low' => StockService::lowStock()->count(),
            'value' => StockItem::query()->get()->sum(fn ($i) => (float) $i->qty * (float) $i->last_cost)]);
    }

    public function show(StockItem $item)
    {
        return view('admin.stock.show', ['item' => $item, 'moves' => $item->movements()->with(['department', 'user'])->limit(40)->get(), 'depts' => Department::query()->orderBy('sort')->pluck('name', 'id')]);
    }

    public function move(Request $r, StockItem $item)
    {
        $d = $r->validate(['action' => 'required|in:in,out,count', 'qty' => 'required|numeric|min:0|max:1000000', 'department_id' => 'nullable|integer', 'unit_cost' => 'nullable|numeric|min:0', 'note' => 'nullable|string|max:150']);
        $qty = (float) $d['qty'];
        try {
            match ($d['action']) {
                'in' => StockService::move($item, $qty, 'in', ['unit_cost' => $d['unit_cost'] ?? null, 'note' => $d['note'] ?? 'Stock in']),
                'out' => StockService::move($item, -$qty, 'out', ['department_id' => $d['department_id'] ?? null, 'note' => $d['note'] ?? 'Taken out']),
                'count' => StockService::move($item, round($qty - (float) $item->qty, 2), 'adjust', ['note' => $d['note'] ?? 'Stock count']),
            };
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Stock updated.');
    }
}
