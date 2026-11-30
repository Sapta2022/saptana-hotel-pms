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
        $this->staffPanels();
        \Illuminate\Support\Facades\Event::listen(\App\Events\GuestCheckedOut::class, [\App\Listeners\CreateCleaningTask::class, 'handleCheckout']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\RoomChanged::class, [\App\Listeners\CreateCleaningTask::class, 'handleRoomChange']);
    }

    /** Panels shown on the phone staff app. Each returns its data when the page is drawn, so the signed-in user is known. */
    private function staffPanels(): void
    {
        $panels = $this->app->make('staff.panels');
        $panels['staff.panels.housekeeping'] = function () {
            $u = auth()->user();
            $show = $u && $u->role === 'housekeeping';

            return ['show' => $show, 'tasks' => $show
                ? \App\Models\HousekeepingTask::query()->with('room')->whereIn('status', ['pending', 'in_progress'])
                    ->where(fn ($q) => $q->where('assigned_to', $u->id)->orWhereNull('assigned_to'))
                    ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderBy('id')->get()
                : collect()];
        };
        $panels['staff.panels.kitchen'] = function () {
            $u = auth()->user();
            $show = $u && $u->role === 'kitchen';

            return ['show' => $show, 'orders' => $show ? \App\Models\Order::query()->with(['room', 'items'])->whereIn('status', ['sent', 'ready'])->orderBy('updated_at')->get() : collect()];
        };
        $panels['staff.panels.maintenance'] = function () {
            $u = auth()->user();
            $show = $u && $u->role === 'maintenance';
            $canReport = $u && \App\Support\Access::allows($u, 'maintenance');

            return ['show' => $show, 'canReport' => $canReport,
                'tickets' => $show ? \App\Models\MaintenanceTicket::query()->with('room')->where('status', '!=', 'resolved')
                    ->where(fn ($q) => $q->where('assigned_to', $u->id)->orWhereNull('assigned_to'))->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->get() : collect(),
                'rooms' => $canReport ? \App\Models\Room::query()->where('active', true)->orderBy('number')->get() : collect()];
        };
    }
}
