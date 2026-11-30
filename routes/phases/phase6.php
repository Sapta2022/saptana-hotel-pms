<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 6: restaurant and room-service orders, kitchen, quick room charges. Loaded inside the /admin group.
Route::middleware('role:'.Access::roles('pos'))->prefix('pos')->name('pos.')->group(function () {
    Route::get('/', [Admin\PosController::class, 'index'])->name('index');
    Route::post('/orders', [Admin\PosController::class, 'store'])->name('store');
    Route::get('/kitchen', [Admin\PosController::class, 'kitchen'])->name('kitchen');
    Route::get('/menu', [Admin\PosController::class, 'menu'])->name('menu');
    Route::post('/menu/{item}/toggle', [Admin\PosController::class, 'toggle'])->name('toggle');
    Route::get('/orders/{order}', [Admin\PosController::class, 'show'])->name('show');
    Route::post('/orders/{order}/items', [Admin\PosController::class, 'addItem'])->name('add');
    Route::post('/orders/{order}/items/{line}/remove', [Admin\PosController::class, 'removeItem'])->name('remove');
    Route::post('/orders/{order}/send', [Admin\PosController::class, 'send'])->name('send');
    Route::get('/orders/{order}/kot', [Admin\PosController::class, 'kot'])->name('kot');
    Route::post('/orders/{order}/advance/{to}', [Admin\PosController::class, 'advance'])->whereIn('to', ['ready', 'served'])->name('advance');
    Route::post('/orders/{order}/bill', [Admin\PosController::class, 'bill'])->name('billit');
    Route::get('/orders/{order}/bill', [Admin\PosController::class, 'printBill'])->name('bill');
    Route::post('/orders/{order}/cancel', [Admin\PosController::class, 'cancel'])->name('cancel');
    Route::post('/orders/{order}/reverse', [Admin\PosController::class, 'reverse'])->name('reverse');
});

Route::middleware('role:'.Access::roles('services'))->group(function () {
    Route::get('/room-charges', [Admin\ServiceChargeController::class, 'index'])->name('services.index');
    Route::post('/room-charges', [Admin\ServiceChargeController::class, 'store'])->name('services.store');
});
