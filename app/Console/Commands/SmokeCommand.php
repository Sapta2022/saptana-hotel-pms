<?php

namespace App\Console\Commands;

use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Resources;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Opens every page of the system as every kind of user and reports anything that breaks (a server error or an
 * exception). Run it after an install or an update: php artisan pms:smoke. It only reads; it changes nothing.
 * A 403 for a role that should not see a page is expected and is counted, not reported as a failure.
 */
class SmokeCommand extends Command
{
    protected $signature = 'pms:smoke {--hotel= : Hotel id (default: the first hotel)}';

    protected $description = 'Open every page as every role and report errors';

    public function handle(): int
    {
        config(['session.driver' => 'array', 'app.debug' => true]);
        $hotel = $this->option('hotel') ? Hotel::findOrFail((int) $this->option('hotel')) : Hotel::query()->orderBy('id')->firstOrFail();
        $kernel = app(Kernel::class);

        // one user per role in this hotel (the owner is not tied to a hotel)
        $users = ['guest' => null];
        $roles = User::query()->withoutGlobalScopes()->where(fn ($q) => $q->where('hotel_id', $hotel->id)->orWhere('role', 'owner'))->get()->groupBy('role');
        foreach ($roles as $role => $list) {
            $users[$role] = $list->first();
        }

        $urls = Tenant::as($hotel->id, fn () => $this->urls());
        $this->info('Hotel: '.$hotel->name.' | pages: '.count($urls['pages']).' | roles: '.implode(', ', array_keys($users)));

        $failures = [];
        $summary = [];
        foreach ($users as $role => $user) {
            $count = ['ok' => 0, 'redirect' => 0, 'denied' => 0, 'missing' => 0, 'error' => 0];
            foreach ($urls['pages'] as $uri) {
                $guestPage = ! str_starts_with($uri, '/admin');
                if ($role === 'guest' && ! $guestPage) {
                    continue; // signed-out visitors are only expected to see the public site
                }
                if ($role !== 'guest' && $guestPage) {
                    continue; // public pages are tested as a visitor
                }
                auth()->guard('web')->forgetUser();
                if ($user) {
                    auth()->guard('web')->setUser($user);
                }
                try {
                    $response = $kernel->handle(Request::create($uri, 'GET'));
                    $code = $response->getStatusCode();
                    $why = (property_exists($response, 'exception') ? $response->exception?->getMessage() : null);
                } catch (\Throwable $e) {
                    $code = 500;
                    $why = $e->getMessage();
                }
                if ($code >= 500) {
                    $count['error']++;
                    $failures[] = [$role, $uri, $code, mb_substr((string) $why, 0, 160)];
                } elseif ($code === 403) {
                    $count['denied']++;
                } elseif ($code === 404) {
                    $count['missing']++;
                    // some pages are 404 on purpose: price quotes need a query, a ticket may have no photo, plans are off
                    $expected = array_filter(['/quote', '/photo', 'subscription-plans', 'invoices.csv'], fn ($x) => str_contains($uri, $x));
                    if (($guestPage || $role === 'owner') && ! $expected) {
                        $failures[] = [$role, $uri, $code, 'not found'];
                    }
                } elseif ($code >= 300) {
                    $count['redirect']++;
                } else {
                    $count['ok']++;
                }
            }
            $summary[] = [$role, $count['ok'], $count['redirect'], $count['denied'], $count['missing'], $count['error']];
        }
        auth()->guard('web')->forgetUser();

        $this->table(['Role', 'Opened OK', 'Redirected', 'Not allowed (403)', 'Not found', 'Errors'], $summary);
        if ($urls['skipped']) {
            $this->line('Skipped (needs a value the command cannot guess): '.implode(', ', $urls['skipped']));
        }
        foreach ($failures as [$role, $uri, $code, $why]) {
            $this->error("$role $uri -> $code $why");
        }
        $this->line($failures ? count($failures).' problem(s) found.' : 'SMOKE_PASS: no page returned an error.');

        return $failures ? self::FAILURE : self::SUCCESS;
    }

    /** Every GET page, with a real record filled in for pages that need one. */
    private function urls(): array
    {
        $pages = [];
        $skipped = [];
        $reference = Reservation::query()->value('reference');
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = '/'.ltrim($route->uri(), '/');
            $name = (string) $route->getName();
            if (str_starts_with($uri, '/_') || str_starts_with($uri, '/storage') || str_contains($uri, 'logout') || $name === 'login' || str_starts_with($uri, '/up')) {
                continue;
            }
            $params = $route->parameterNames();
            if (! $params) {
                $pages[] = $uri;

                continue;
            }
            $models = [];
            foreach ($route->signatureParameters(['subClass' => UrlRoutable::class]) as $p) {
                $models[$p->getName()] = $p->getType()?->getName();
            }
            $filled = $uri;
            $ok = true;
            foreach ($params as $p) {
                if ($p === 'resource') {
                    foreach (Resources::all() as $key => $def) {
                        $page = str_replace('{resource}', $key, $uri);
                        if (str_contains($page, '{id}')) {
                            $q = isset($def['model']) ? $def['model']::query() : null;
                            if ($q && isset($def['scope'])) {
                                $q = ($def['scope'])($q);
                            }
                            $id = $q?->value('id');
                            if ($id === null) {
                                continue; // nothing to edit in this list yet
                            }
                            $page = str_replace('{id}', (string) $id, $page);
                        }
                        $pages[] = $page;
                    }
                    $ok = false;
                    break;
                }
                $value = null;
                if (isset($models[$p]) && class_exists($models[$p])) {
                    $value = $models[$p]::query()->first()?->getRouteKey();
                } elseif ($p === 'reference' || $p === 'code') {
                    $value = $reference;
                }
                if ($value === null) {
                    $ok = false;
                    $skipped[] = $uri;
                    break;
                }
                $filled = str_replace('{'.$p.'}', (string) $value, $filled);
                $filled = str_replace('{'.$p.'?}', (string) $value, $filled);
            }
            if ($ok) {
                $pages[] = preg_replace('#/\{[^}]+\?\}#', '', $filled);
            }
        }

        return ['pages' => array_values(array_unique($pages)), 'skipped' => array_values(array_unique($skipped))];
    }
}
