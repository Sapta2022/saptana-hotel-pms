<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 8: rate calendar, group blocks, OTA calendars and channel link. Loaded inside the /admin group.
Route::middleware('role:'.Access::roles('rates'))->group(function () {
    Route::get('/rates/calendar', [Admin\RateCalendarController::class, 'index'])->name('rates.calendar');
    Route::get('/groups', [Admin\GroupBlockController::class, 'index'])->name('groups.index');
    Route::post('/groups', [Admin\GroupBlockController::class, 'store'])->name('groups.store');
    Route::get('/groups/{block}', [Admin\GroupBlockController::class, 'show'])->name('groups.show');
    Route::post('/groups/{block}/book', [Admin\GroupBlockController::class, 'book'])->name('groups.book');
    Route::post('/groups/{block}/release', [Admin\GroupBlockController::class, 'release'])->name('groups.release');
    Route::post('/groups/{block}/convert', [Admin\GroupBlockController::class, 'convert'])->name('groups.convert');
    Route::delete('/groups/{block}', [Admin\GroupBlockController::class, 'destroy'])->name('groups.destroy');
});

Route::middleware('role:'.Access::roles('distribution'))->prefix('channels')->name('channels.')->group(function () {
    Route::get('/', [Admin\ChannelController::class, 'index'])->name('index');
    Route::post('/connection', [Admin\ChannelController::class, 'save'])->name('save');
    Route::post('/push', [Admin\ChannelController::class, 'pushNow'])->name('push');
    Route::post('/simulate', [Admin\ChannelController::class, 'simulate'])->name('simulate');
    Route::post('/feeds', [Admin\ChannelController::class, 'storeFeed'])->name('feeds.store');
    Route::post('/feeds/sync', [Admin\ChannelController::class, 'syncAll'])->name('feeds.sync-all');
    Route::post('/feeds/{feed}/sync', [Admin\ChannelController::class, 'syncFeed'])->name('feeds.sync');
    Route::post('/feeds/{feed}/toggle', [Admin\ChannelController::class, 'toggleFeed'])->name('feeds.toggle');
    Route::delete('/feeds/{feed}', [Admin\ChannelController::class, 'destroyFeed'])->name('feeds.destroy');
});
