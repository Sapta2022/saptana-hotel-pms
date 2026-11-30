<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 5: housekeeping, maintenance, lost and found. Loaded inside the /admin group.
Route::middleware('role:'.Access::roles('housekeeping'))->group(function () {
    Route::get('/housekeeping', [Admin\HousekeepingController::class, 'index'])->name('housekeeping.index');
    Route::post('/housekeeping/tasks', [Admin\HousekeepingController::class, 'store'])->name('housekeeping.store');
    Route::post('/housekeeping/plan', [Admin\HousekeepingController::class, 'plan'])->name('housekeeping.plan');
    Route::post('/housekeeping/tasks/{task}/assign', [Admin\HousekeepingController::class, 'assign'])->name('housekeeping.assign');
    Route::post('/housekeeping/tasks/{task}/start', [Admin\HousekeepingController::class, 'start'])->name('housekeeping.start');
    Route::post('/housekeeping/tasks/{task}/item', [Admin\HousekeepingController::class, 'item'])->name('housekeeping.item');
    Route::post('/housekeeping/tasks/{task}/complete', [Admin\HousekeepingController::class, 'complete'])->name('housekeeping.complete');
    Route::post('/housekeeping/tasks/{task}/skip', [Admin\HousekeepingController::class, 'skip'])->name('housekeeping.skip');
    Route::post('/housekeeping/rooms/{room}/inspect', [Admin\HousekeepingController::class, 'inspect'])->name('housekeeping.inspect');
    Route::post('/housekeeping/rooms/{room}/status', [Admin\HousekeepingController::class, 'roomStatus'])->name('housekeeping.room-status');

    Route::get('/lost-found', [Admin\LostFoundController::class, 'index'])->name('lostfound.index');
    Route::post('/lost-found', [Admin\LostFoundController::class, 'store'])->name('lostfound.store');
    Route::post('/lost-found/{item}', [Admin\LostFoundController::class, 'update'])->name('lostfound.update');
});

Route::middleware('role:'.Access::roles('maintenance'))->group(function () {
    Route::get('/maintenance', [Admin\MaintenanceController::class, 'index'])->name('maintenance.index');
    Route::post('/maintenance', [Admin\MaintenanceController::class, 'store'])->name('maintenance.store');
    Route::post('/maintenance/{ticket}/assign', [Admin\MaintenanceController::class, 'assign'])->name('maintenance.assign');
    Route::post('/maintenance/{ticket}/start', [Admin\MaintenanceController::class, 'start'])->name('maintenance.start');
    Route::post('/maintenance/{ticket}/resolve', [Admin\MaintenanceController::class, 'resolve'])->name('maintenance.resolve');
    Route::post('/maintenance/{ticket}/reopen', [Admin\MaintenanceController::class, 'reopen'])->name('maintenance.reopen');
    Route::get('/maintenance/{ticket}/photo', [Admin\MaintenanceController::class, 'photo'])->name('maintenance.photo');
});
