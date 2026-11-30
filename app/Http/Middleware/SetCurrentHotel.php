<?php

namespace App\Http\Middleware;

use App\Models\Hotel;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

class SetCurrentHotel
{
    public function handle(Request $request, Closure $next)
    {
        Tenant::reset();

        if ($request->is('admin', 'admin/*', 'staff', 'staff/*')) {
            // Staff area: the signed-in user decides the hotel.
            $user = $request->user();
            if ($user) {
                $ids = $user->accessibleHotelIds();
                $chosen = (int) $request->session()->get('hotel_id');
                if ($user->isOwner() && ! $ids) {
                    $ids = Hotel::query()->pluck('id')->all();
                }
                $id = ($chosen && in_array($chosen, $ids, true)) ? $chosen : ($ids[0] ?? null);
                Tenant::set($id);
            }
        } else {
            // Public site: match the domain, otherwise the default hotel.
            $hotel = Hotel::query()->where('active', true)->where('domain', $request->getHost())->first()
                ?? Hotel::query()->where('active', true)->where('slug', config('hotel.default_slug'))->first()
                ?? Hotel::query()->where('active', true)->orderBy('id')->first();
            Tenant::set($hotel?->id);
        }

        view()->share('currentHotel', Tenant::hotel());

        return $next($request);
    }
}
