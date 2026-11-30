<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 3: front desk. Loaded inside the /admin group.
Route::middleware('role:'.Access::roles('reservations'))->group(function () {
    Route::get('/reservations/{reservation}/check-in', [Admin\FrontDeskController::class, 'checkInForm'])->name('checkin.form');
    Route::post('/reservations/{reservation}/check-in', [Admin\FrontDeskController::class, 'checkIn'])->name('checkin.store');
    Route::get('/reservations/{reservation}/check-out', [Admin\FrontDeskController::class, 'checkOutForm'])->name('checkout.form');
    Route::post('/reservations/{reservation}/check-out', [Admin\FrontDeskController::class, 'checkOut'])->name('checkout.store');
    Route::post('/reservations/{reservation}/room', [Admin\FrontDeskController::class, 'changeRoom'])->name('reservations.room');
    Route::post('/reservations/{reservation}/dates', [Admin\FrontDeskController::class, 'dates'])->name('reservations.dates');
    Route::get('/form-c', [Admin\FrontDeskController::class, 'formC'])->name('formc.index');
    Route::get('/reservations/{reservation}/form-c', [Admin\FrontDeskController::class, 'formCSheet'])->name('formc.sheet');
    Route::post('/reservations/{reservation}/form-c', [Admin\FrontDeskController::class, 'formCFiled'])->name('formc.filed');
});

Route::middleware('role:'.Access::roles('guests'))->group(function () {
    Route::get('/guests', [Admin\GuestController::class, 'index'])->name('guests.index');
    Route::get('/guests/{guest}', [Admin\GuestController::class, 'show'])->name('guests.show');
    Route::put('/guests/{guest}', [Admin\GuestController::class, 'update'])->name('guests.update');
    Route::get('/guests/{guest}/file/{type}', [Admin\GuestController::class, 'file'])->name('guests.file');
    Route::post('/guests/{guest}/merge', [Admin\GuestController::class, 'merge'])->name('guests.merge');
});

Route::middleware('role:'.Access::roles('setup'))->get('/activity', [Admin\ActivityController::class, 'index'])->name('activity');
