<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Models\StaffNotification;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** The installable staff app (a PWA). It works on any phone with no app-store listing. */
class StaffAppController extends Controller
{
    public function index()
    {
        $u = auth()->user();
        $alerts = StaffNotification::query()
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $u->id))
            ->where(fn ($q) => $q->whereNull('role')->orWhere('role', $u->role))
            ->latest()->limit(30)->get();

        return view('staff.app', ['alerts' => $alerts, 'extra' => app('staff.panels')]);
    }

    public function read(StaffNotification $notification)
    {
        $notification->update(['read_at' => now()]);

        return back();
    }

    /** Lets a phone register for web push. Sending needs VAPID keys (see config/services.php). */
    public function subscribe(Request $r)
    {
        $d = $r->validate(['endpoint' => 'required|string|max:500', 'keys.p256dh' => 'nullable|string', 'keys.auth' => 'nullable|string']);
        PushSubscription::updateOrCreate(
            ['user_id' => auth()->id(), 'endpoint' => $d['endpoint']],
            ['p256dh' => $d['keys']['p256dh'] ?? null, 'auth' => $d['keys']['auth'] ?? null]
        );

        return response()->json(['ok' => true]);
    }

    public function alerts()
    {
        $u = auth()->user();
        $n = StaffNotification::query()->whereNull('read_at')
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $u->id))
            ->where(fn ($q) => $q->whereNull('role')->orWhere('role', $u->role))
            ->latest()->limit(5)->get(['id', 'title', 'body', 'url']);

        return response()->json($n);
    }

    public function manifest()
    {
        $h = Tenant::hotel();

        return response()->json([
            'name' => ($h?->name ?? 'Hotel').' Staff', 'short_name' => 'Staff', 'start_url' => '/staff', 'scope' => '/',
            'display' => 'standalone', 'background_color' => '#14202b', 'theme_color' => '#14202b',
            'icons' => [['src' => '/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable']],
        ])->header('Content-Type', 'application/manifest+json');
    }
}
