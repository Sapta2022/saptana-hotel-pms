<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Services\OrderService;
use Illuminate\Http\Request;
use RuntimeException;

class PosController extends Controller
{
    public function index(Request $r)
    {
        $show = $r->input('show', 'live');
        $orders = Order::query()->with(['room', 'items'])
            ->when($show === 'live', fn ($q) => $q->whereIn('status', OrderService::LIVE))
            ->when($show === 'today', fn ($q) => $q->whereDate('created_at', today()))
            ->latest('id')->limit(80)->get();

        return view('admin.pos.index', [
            'orders' => $orders, 'show' => $show,
            'inHouse' => Reservation::query()->with(['guest', 'room'])->where('status', 'checked_in')->whereNotNull('room_id')->get()->sortBy(fn ($x) => $x->room->number),
            'todayTotal' => (float) Order::query()->where('status', 'billed')->whereDate('billed_at', today())->sum('total'),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['type' => 'required|in:'.implode(',', array_keys(OrderService::TYPES)), 'table_label' => 'nullable|string|max:20', 'room_id' => 'nullable|integer', 'notes' => 'nullable|string|max:300']);
        try {
            $o = OrderService::open($d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.pos.show', $o);
    }

    public function show(Order $order)
    {
        $order->load(['room', 'items', 'reservation.guest']);

        return view('admin.pos.show', [
            'o' => $order, 'menu' => MenuCategory::query()->where('active', true)->with(['items' => fn ($q) => $q->orderBy('name')])->orderBy('sort')->get(),
            'live' => in_array($order->status, OrderService::LIVE, true),
        ]);
    }

    public function addItem(Request $r, Order $order)
    {
        $d = $r->validate(['menu_item_id' => 'required|integer', 'quantity' => 'required|integer|min:1|max:99', 'note' => 'nullable|string|max:120']);

        return $this->guard(fn () => OrderService::addItem($order, MenuItem::query()->findOrFail($d['menu_item_id']), $d['quantity'], $d['note'] ?? null), null);
    }

    public function removeItem(Order $order, OrderItem $line)
    {
        return $this->guard(fn () => OrderService::removeItem($order, $line), null);
    }

    public function send(Order $order)
    {
        try {
            OrderService::send($order);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.pos.show', $order)->with('ok', 'Sent to the kitchen.')->with('print_kot', true);
    }

    public function kot(Order $order)
    {
        $order->load(['room', 'items']);

        return view('admin.pos.kot', ['o' => $order, 'lines' => $order->items->whereNotNull('sent_at')->sortBy('sent_at')->groupBy(fn ($l) => $l->sent_at->format('H:i:s'))]);
    }

    public function advance(Order $order, string $to)
    {
        return $this->guard(fn () => OrderService::advance($order, $to), 'Order '.$order->number.' marked '.$to.'.');
    }

    public function bill(Request $r, Order $order)
    {
        $d = $r->validate(['payment_method' => 'nullable|in:cash,upi,card']);
        try {
            OrderService::bill($order, $d['payment_method'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.pos.bill', $order)->with('ok', $order->fresh()->payment_method ? 'Paid. Bill ready to print.' : 'Charged to room '.$order->room?->number.'.');
    }

    public function printBill(Order $order)
    {
        $order->load(['room', 'items', 'reservation.guest']);
        abort_unless($order->status === 'billed', 404);

        return view('admin.pos.bill', ['o' => $order]);
    }

    public function cancel(Request $r, Order $order)
    {
        $d = $r->validate(['reason' => 'required|string|max:200']);

        return $this->guard(fn () => OrderService::cancel($order, $d['reason']), 'Order cancelled.');
    }

    public function reverse(Request $r, Order $order)
    {
        abort_unless(auth()->user()->hasRole('manager'), 403);
        $d = $r->validate(['reason' => 'required|string|max:200']);

        return $this->guard(fn () => OrderService::reverseRoomCharge($order, $d['reason']), 'Taken off the room bill. The order is open again.');
    }

    /** Big-screen view for the kitchen: what to cook, oldest first. */
    public function kitchen()
    {
        $orders = Order::query()->with(['room', 'items'])->whereIn('status', ['sent', 'ready'])->orderBy('updated_at')->get();

        return view('admin.pos.kitchen', ['orders' => $orders]);
    }

    public function menu()
    {
        return view('admin.pos.menu', ['cats' => MenuCategory::query()->with(['items' => fn ($q) => $q->orderBy('name')])->orderBy('sort')->get()]);
    }

    /** Mark a dish sold out (or back on) without opening the setup screen. */
    public function toggle(MenuItem $item)
    {
        $item->update(['available' => ! $item->available]);

        return back()->with('ok', $item->name.($item->available ? ' is back on the menu.' : ' marked sold out.'));
    }

    private function guard(callable $fn, ?string $ok)
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return $ok ? back()->with('ok', $ok) : back();
    }
}
