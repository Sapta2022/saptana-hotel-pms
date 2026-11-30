<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Later phases add panels to the staff app: app('staff.panels')['view.name'] = fn () => [...data];
        $this->app->singleton('staff.panels', fn () => new \ArrayObject);
    }

    public function boot(): void
    {
        Paginator::defaultView('pagination');
    }
}
