<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChannelConnection;
use App\Models\ChannelSyncLog;
use App\Models\IcalFeed;
use App\Models\RoomType;
use App\Services\ChannelManager;
use App\Services\IcalService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ChannelController extends Controller
{
    public function index()
    {
        $c = ChannelManager::connection();

        return view('admin.channels.index', [
            'c' => $c, 'k' => $c?->creds() ?? [], 'feeds' => IcalFeed::query()->with('roomType')->orderBy('id')->get(),
            'types' => RoomType::query()->where('active', true)->orderBy('sort')->get(),
            'logs' => ChannelSyncLog::query()->latest('id')->limit(40)->get(),
        ]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['provider' => 'required|in:'.implode(',', array_keys(ChannelManager::PROVIDERS)), 'status' => 'required|in:not_connected,demo,live',
            'property_id' => 'nullable|string|max:80', 'endpoint' => 'nullable|url|max:300', 'api_key' => 'nullable|string|max:300', 'auto_push' => 'nullable|boolean']);
        if ($d['status'] === 'live' && $d['provider'] !== 'custom_http') {
            return back()->withInput()->with('err', 'Only the custom HTTP provider can go live for now. Use demo mode until a vendor adapter is written.');
        }
        $c = ChannelManager::connection() ?? new ChannelConnection;
        $k = $c->exists ? $c->creds() : [];
        if (($d['endpoint'] ?? null) !== null) {
            $k['endpoint'] = $d['endpoint'];
        }
        if (! empty($d['api_key'])) {
            $k['api_key'] = $d['api_key']; // a blank box keeps the saved key
        }
        if ($d['status'] === 'live' && empty($k['endpoint'])) {
            return back()->withInput()->with('err', 'Live mode needs an endpoint address.');
        }
        $c->fill(['provider' => $d['provider'], 'status' => $d['status'], 'property_id' => $d['property_id'] ?? null, 'auto_push' => $r->boolean('auto_push')]);
        $c->webhook_token ??= Str::random(40);
        $c->setCreds($k);
        $c->save();

        return back()->with('ok', 'Channel link saved.');
    }

    public function pushNow()
    {
        [$status, $detail] = ChannelManager::pushAll();

        return back()->with($status === 'failed' ? 'err' : 'ok', $detail);
    }

    /** Demo helper: pretend the OTA sent a booking, so the whole flow can be shown without a vendor account. */
    public function simulate(Request $r)
    {
        $d = $r->validate(['channel' => 'required|string|max:40', 'action' => 'required|in:new,modified,cancelled', 'reference' => 'required|string|max:60',
            'room_type_id' => 'required|integer', 'check_in' => 'required_unless:action,cancelled|nullable|date', 'check_out' => 'required_unless:action,cancelled|nullable|date|after:check_in',
            'guest_name' => 'nullable|string|max:120', 'amount' => 'nullable|numeric']);
        $out = ChannelManager::receive($d)[0];

        return back()->with($out['result'] === 'failed' ? 'err' : 'ok', 'Channel message: '.$out['result'].' '.$out['detail']);
    }

    public function storeFeed(Request $r)
    {
        $d = $r->validate(['room_type_id' => 'required|integer', 'channel_name' => 'required|string|max:60', 'import_url' => 'nullable|url|max:500']);
        RoomType::query()->findOrFail($d['room_type_id']);
        IcalFeed::create($d + ['export_token' => Str::random(40), 'active' => true]);

        return back()->with('ok', 'Calendar link added. Give the export link below to the channel.');
    }

    public function syncFeed(IcalFeed $feed)
    {
        $s = IcalService::import($feed);

        return back()->with(isset($s['error']) ? 'err' : 'ok', $feed->fresh()->last_status);
    }

    public function syncAll()
    {
        $s = IcalService::syncAll();

        return back()->with($s['errors'] ? 'err' : 'ok', 'Synced '.$s['feeds'].' calendar(s), '.$s['errors'].' with errors. See the log below.');
    }

    public function toggleFeed(IcalFeed $feed)
    {
        $feed->update(['active' => ! $feed->active]);

        return back()->with('ok', 'Calendar '.($feed->active ? 'switched on.' : 'paused.'));
    }

    public function destroyFeed(IcalFeed $feed)
    {
        $feed->delete();

        return back()->with('ok', 'Calendar link removed. Bookings already imported stay in place.');
    }
}
