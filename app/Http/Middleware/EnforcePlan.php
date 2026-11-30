<?php

namespace App\Http\Middleware;

use App\Services\Subscriptions;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/** Blocks a back-office page when the hotel's plan does not include its module. */
class EnforcePlan
{
    public function handle(Request $request, Closure $next)
    {
        $module = Subscriptions::moduleForRoute($request->route()?->getName());
        if ($module && ! Subscriptions::moduleEnabled(Tenant::id(), $module)) {
            abort(403, 'Your plan does not include this part of the system. Ask your provider to add it.');
        }

        return $next($request);
    }
}
