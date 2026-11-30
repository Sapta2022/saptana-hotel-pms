<?php

namespace App\Http\Controllers;

use App\Models\ChannelConnection;
use App\Models\IcalFeed;
use App\Services\ChannelManager;
use App\Services\IcalService;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Public, unauthenticated endpoints for channels. Each is protected by a long random token in the link. */
class DistributionController extends Controller
{
    public function ical(string $token)
    {
        $feed = IcalFeed::withoutGlobalScopes()->where('export_token', $token)->where('active', true)->firstOrFail();

        return Tenant::as($feed->hotel_id, fn () => response(IcalService::export($feed->load('roomType')), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'max-age=300']));
    }

    public function webhook(Request $r, string $token)
    {
        $c = ChannelConnection::withoutGlobalScopes()->where('webhook_token', $token)->whereIn('status', ['demo', 'live'])->firstOrFail();

        return Tenant::as($c->hotel_id, fn () => response()->json(['results' => ChannelManager::receive($r->json()->all() ?: $r->all())]));
    }
}
