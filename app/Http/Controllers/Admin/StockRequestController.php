<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StockItem;
use App\Models\StockRequest;
use App\Services\StockService;
use App\Support\Access;
use Illuminate\Http\Request;
use RuntimeException;

/** Any department can ask the store for items; the store (and managers) issue or decline them. */
class StockRequestController extends Controller
{
    private function mayHandle(): bool
    {
        return Access::allows(auth()->user(), 'inventory');
    }

    public function index()
    {
        $u = auth()->user();
        $q = StockRequest::query()->with(['item', 'department', 'requester'])->latest('id');
        if (! $this->mayHandle()) {
            $q->where('requested_by', $u->id);
        }

        return view('admin.requests.index', ['requests' => $q->limit(80)->get(), 'handle' => $this->mayHandle(), 'items' => StockItem::query()->where('active', true)->orderBy('name')->get()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['stock_item_id' => 'required|integer', 'quantity' => 'required|numeric|min:0.01|max:100000', 'note' => 'nullable|string|max:150']);
        try {
            StockService::request($d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Request sent to the store.');
    }

    public function issue(Request $r, StockRequest $req)
    {
        abort_unless($this->mayHandle(), 403);
        $d = $r->validate(['quantity' => 'nullable|numeric|min:0.01']);
        try {
            StockService::issue($req, isset($d['quantity']) ? (float) $d['quantity'] : null);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Issued.');
    }

    public function reject(StockRequest $req)
    {
        abort_unless($this->mayHandle(), 403);
        try {
            StockService::reject($req);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Request declined.');
    }
}
