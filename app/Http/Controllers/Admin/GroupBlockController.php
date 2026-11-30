<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\GroupBlock;
use App\Models\RoomType;
use App\Services\GroupBlockService;
use Illuminate\Http\Request;
use RuntimeException;

class GroupBlockController extends Controller
{
    public function index()
    {
        $blocks = GroupBlock::query()->with(['roomType', 'company'])->orderByRaw("case status when 'held' then 0 else 1 end")->orderBy('start_date')->get();
        $blocks->each(fn ($b) => $b->picked = GroupBlockService::pickup($b));

        return view('admin.groups.index', [
            'blocks' => $blocks, 'types' => RoomType::query()->where('active', true)->orderBy('sort')->get(),
            'companies' => Company::query()->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'room_type_id' => 'required|integer', 'rooms' => 'required|integer|min:1|max:200',
            'start_date' => 'required|date|after_or_equal:today', 'end_date' => 'required|date|after_or_equal:start_date',
            'release_date' => 'nullable|date', 'rate' => 'nullable|numeric|min:0', 'company_id' => 'nullable|integer', 'notes' => 'nullable|string|max:1000',
        ]);
        try {
            $b = GroupBlockService::create($d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return redirect()->route('admin.groups.show', $b)->with('ok', 'Rooms are on hold for '.$b->name.'.');
    }

    public function show(GroupBlock $block)
    {
        $block->load(['roomType', 'company']);

        return view('admin.groups.show', [
            'b' => $block, 'picked' => GroupBlockService::pickup($block),
            'rows' => \App\Models\Reservation::query()->with(['guest', 'room'])->where('group_block_id', $block->id)->orderBy('id')->get(),
        ]);
    }

    public function book(Request $r, GroupBlock $block)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email', 'check_in' => 'nullable|date', 'check_out' => 'nullable|date|after:check_in', 'adults' => 'nullable|integer|min:1|max:10']);
        try {
            $res = GroupBlockService::book($block, $d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Added '.$res->reference.' to the group.');
    }

    public function release(GroupBlock $block)
    {
        try {
            GroupBlockService::release($block, 'released by '.auth()->user()->name);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Unused rooms are back on sale. Guests already added keep their rooms.');
    }

    public function convert(GroupBlock $block)
    {
        try {
            $n = GroupBlockService::convert($block);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', $n.' booking(s) made for the unused rooms. Fill in the guest names when you have them.');
    }

    public function destroy(GroupBlock $block)
    {
        if (\App\Models\Reservation::query()->where('group_block_id', $block->id)->exists()) {
            return back()->with('err', 'This group has bookings. Release it instead of deleting it.');
        }
        $block->delete();
        \App\Services\ChannelManager::touchType($block->roomType);

        return redirect()->route('admin.groups.index')->with('ok', 'Group deleted.');
    }
}
