<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();

        if (! $user || ! $user->active) {
            abort(403, 'Your account is not active.');
        }

        // Owners pass every role check.
        if (! $user->hasRole(...$roles)) {
            abort(403, 'You do not have access to this page.');
        }

        return $next($request);
    }
}
