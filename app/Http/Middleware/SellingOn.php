<?php

namespace App\Http\Middleware;

use App\Support\AppSettings;
use Closure;
use Illuminate\Http\Request;

/** Plans, subscriptions and subscription invoices exist only when the owner turned on "I sell this system by subscription". */
class SellingOn
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(AppSettings::sellPlans(), 404);

        return $next($request);
    }
}
