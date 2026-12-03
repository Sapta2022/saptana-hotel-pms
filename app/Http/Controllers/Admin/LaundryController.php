<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LaundryOrder;
use App\Models\Reservation;
use App\Models\ServiceItem;
use App\Services\LaundryService;
use Illuminate\Http\Request;
use RuntimeException;

class LaundryController extends Controller
{
    public function index(Request $r)
    {
        $show = $r->input('show', 'live');
        $orders = LaundryOrder::query()->with(['room', 'items'])
            ->when($show === 'live', fn ($q) => $q->whereIn('status', ['received', 'washing', 'ready']))
            ->when($show === 'today', fn ($q) => $q->whereDate('created_at', today()))
            ->when($show === 'done', fn ($q) => $q->whereIn('status', ['delivered', 'cancelled']))
            ->orderBy('due_at')->limit(120)->get();

        return view('admin.laundry.index', ['orders' => $orders, 'show' => $show]);
    }

    public function create()
    {
        return view('admin.laundry.create', [
            'inHouse' => Reservation::query()->with(['guest', 'room'])->where('status', 'checked_in')->whereNotNull('room_id')->get()->sortBy(fn ($x) => $x->room->number),
            'prices' => ServiceItem::query()->where('category', 'laundry')->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'kind' => 'required|in:'.implode(',', array_keys(LaundryService::KINDS)), 'room_id' => 'nullable|integer', 'customer_name' => 'nullable|string|max:120',
            'customer_phone' => 'nullable|string|max:30', 'service' => 'required|in:regular,express', 'notes' => 'nullable|string|max:300',
            'qty' => 'nullable|array', 'qty.*' => 'nullable|integer|min:0|max:99', 'linen' => 'nullable|array', 'linen.*' => 'nullable|integer|min:0|max:999',
        ]);
        try {
            $o = LaundryService::create($d, $d['qty'] ?? []);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.laundry.show', $o)->with('ok', 'Laundry order '.$o->number.' received.');
    }

    public function show(LaundryOrder $order)
    {
        return view('admin.laundry.show', ['o' => $order->load(['room', 'items', 'reservation.guest'])]);
    }

    public function slip(LaundryOrder $order)
    {
        return view('admin.laundry.slip', ['o' => $order->load(['room', 'items'])]);
    }

    public function advance(LaundryOrder $order, string $to)
    {
        try {
            LaundryService::advance($order, $to);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', $order->number.' marked '.$to.'.');
    }

    public function charge(Request $r, LaundryOrder $order)
    {
        $d = $r->validate(['payment_method' => 'nullable|in:cash,upi,card']);
        try {
            LaundryService::charge($order, $d['payment_method'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', ($d['payment_method'] ?? null) ? 'Payment taken.' : 'Charged to room '.$order->room?->number.'.');
    }

    public function cancel(LaundryOrder $order)
    {
        try {
            LaundryService::cancel($order);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', $order->number.' cancelled.');
    }
}
