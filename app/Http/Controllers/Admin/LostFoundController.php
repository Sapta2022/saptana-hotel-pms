<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LostFoundItem;
use App\Models\Reservation;
use App\Models\Room;
use App\Support\Activity;
use Illuminate\Http\Request;

class LostFoundController extends Controller
{
    public function index(Request $r)
    {
        $status = $r->input('status', 'stored');
        $items = LostFoundItem::query()->with('room')->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('item', 'like', '%'.$r->q.'%')->orWhere('description', 'like', '%'.$r->q.'%')))
            ->orderByDesc('found_on')->orderByDesc('id')->paginate(20)->withQueryString();
        // The last guest to leave the room on or before the day the item was found: a lead on the owner.
        $owners = [];
        foreach ($items as $i) {
            if ($i->room_id) {
                $owners[$i->id] = Reservation::query()->with('guest')->where('room_id', $i->room_id)->where('status', 'checked_out')
                    ->whereDate('checked_out_at', '<=', $i->found_on->copy()->addDay()->toDateString())->orderByDesc('checked_out_at')->first();
            }
        }

        return view('admin.lostfound.index', ['items' => $items, 'owners' => $owners, 'status' => $status, 'rooms' => Room::query()->orderBy('number')->get()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['item' => 'required|string|max:150', 'description' => 'nullable|string|max:500', 'room_id' => 'nullable|integer', 'found_on' => 'required|date|before_or_equal:today', 'found_by' => 'nullable|string|max:80']);
        $i = LostFoundItem::create($d + ['status' => 'stored']);
        Activity::log('lostfound.added', $i, 'Found: '.$i->item);

        return back()->with('ok', 'Item logged.');
    }

    public function update(Request $r, LostFoundItem $item)
    {
        $d = $r->validate(['status' => 'required|in:returned,disposed,stored', 'claimed_by' => 'required_if:status,returned|nullable|string|max:120']);
        $item->update([
            'status' => $d['status'], 'claimed_by' => $d['status'] === 'returned' ? $d['claimed_by'] : $item->claimed_by,
            'returned_on' => $d['status'] === 'stored' ? null : today()->toDateString(),
        ]);
        Activity::log('lostfound.'.$d['status'], $item, $item->item.' '.$d['status'].($d['status'] === 'returned' ? ' to '.$d['claimed_by'] : ''));

        return back()->with('ok', 'Updated.');
    }
}
