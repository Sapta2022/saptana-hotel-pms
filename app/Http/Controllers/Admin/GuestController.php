<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GuestController extends Controller
{
    public function index(Request $r)
    {
        $q = Guest::query()->withCount('reservations')->orderByDesc('id');
        if ($s = trim((string) $r->input('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")->orWhere('email', 'like', "%$s%")
                ->orWhere('id_number', 'like', "%$s%")->orWhere('passport_no', 'like', "%$s%"));
        }
        foreach (['vip' => 'vip', 'foreign' => 'is_foreign', 'blacklisted' => 'blacklisted'] as $param => $col) {
            if ($r->boolean($param)) {
                $q->where($col, true);
            }
        }

        return view('admin.guests.index', ['rows' => $q->paginate(25)->withQueryString()]);
    }

    public function show(Guest $guest)
    {
        $stays = $guest->reservations()->with(['roomType', 'room'])->orderByDesc('check_in')->get();
        $spend = (float) $stays->whereIn('status', ['checked_in', 'checked_out'])->sum('total_amount');

        return view('admin.guests.show', compact('guest', 'stays', 'spend'));
    }

    public function update(Request $r, Guest $guest)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email', 'address' => 'nullable|string|max:250',
            'city' => 'nullable|string|max:80', 'nationality' => 'nullable|string|max:60', 'id_type' => 'nullable|string', 'id_number' => 'nullable|string|max:60',
            'passport_no' => 'nullable|string|max:30', 'visa_no' => 'nullable|string|max:30', 'visa_expiry' => 'nullable|date', 'notes' => 'nullable|string',
            'blacklist_reason' => 'nullable|string|max:200',
        ]);
        $d['is_foreign'] = $r->boolean('is_foreign');
        $d['vip'] = $r->boolean('vip');
        $d['blacklisted'] = $r->boolean('blacklisted');
        if (! $d['blacklisted']) {
            $d['blacklist_reason'] = null;
        }
        $guest->update($d);
        Activity::log('guest.updated', $guest, 'Updated guest '.$guest->name);

        return back()->with('ok', 'Guest saved.');
    }

    /** ID scans are private files: only signed-in staff with guest access can open them. */
    public function file(Guest $guest, string $type)
    {
        $col = ['id' => 'id_photo_path', 'visa' => 'visa_photo_path', 'photo' => 'guest_photo_path'][$type] ?? abort(404);
        $path = $guest->{$col};
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        Activity::log('guest.file_viewed', $guest, 'Opened '.$type.' scan of '.$guest->name);

        return Storage::disk('local')->response($path);
    }

    public function merge(Request $r, Guest $guest)
    {
        $d = $r->validate(['into' => 'required|integer']);
        $keep = Guest::query()->findOrFail($d['into']);
        if ($keep->id === $guest->id) {
            return back()->with('err', 'Pick a different guest to merge into.');
        }
        \App\Models\Reservation::query()->where('guest_id', $guest->id)->update(['guest_id' => $keep->id]);
        \App\Models\StayGuest::query()->where('guest_id', $guest->id)->update(['guest_id' => $keep->id]);
        $keep->increment('stays_count', $guest->stays_count);
        Activity::log('guest.merged', $keep, 'Merged duplicate '.$guest->name.' into '.$keep->name);
        $guest->delete();

        return redirect()->route('admin.guests.show', $keep)->with('ok', 'Duplicate merged.');
    }
}
