<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 9: chain dashboard (owner only), subscriptions, Tally export, go-live checklist. Loaded inside the /admin group.
Route::middleware('role:owner')->prefix('chain')->name('chain.')->group(function () {
    Route::get('/', [Admin\ChainController::class, 'index'])->name('index');
    Route::post('/multi', [Admin\ChainController::class, 'multi'])->name('multi');
    Route::post('/selling', [Admin\ChainController::class, 'selling'])->name('selling');
    Route::post('/hotels', [Admin\ChainController::class, 'store'])->name('store');
    Route::get('/hotels/{hotel}', [Admin\ChainController::class, 'hotel'])->name('hotel');
    Route::put('/hotels/{hotel}', [Admin\ChainController::class, 'update'])->name('update');
    Route::middleware(\App\Http\Middleware\SellingOn::class)->post('/hotels/{hotel}/subscription', [Admin\ChainController::class, 'saveSubscription'])->name('subscription');
    Route::post('/hotels/{hotel}/toggle', [Admin\ChainController::class, 'toggle'])->name('toggle');
    Route::middleware(\App\Http\Middleware\SellingOn::class)->post('/hotels/{hotel}/invoice', [Admin\ChainController::class, 'invoice'])->name('invoice');
    Route::middleware(\App\Http\Middleware\SellingOn::class)->get('/invoices.csv', [Admin\ChainController::class, 'invoicesCsv'])->name('invoices.csv');
    Route::middleware(\App\Http\Middleware\SellingOn::class)->get('/invoices/{invoice}', [Admin\ChainController::class, 'showInvoice'])->name('invoices.show');
    Route::middleware(\App\Http\Middleware\SellingOn::class)->post('/invoices/{invoice}/pay', [Admin\ChainController::class, 'pay'])->name('invoices.pay');
});

Route::middleware('role:'.Access::roles('reports'))->prefix('tally')->name('tally.')->group(function () {
    Route::get('/', [Admin\TallyController::class, 'index'])->name('index');
    Route::post('/settings', [Admin\TallyController::class, 'settings'])->name('settings');
    Route::get('/download', [Admin\TallyController::class, 'download'])->name('download');
});

Route::middleware('role:'.Access::roles('setup'))->prefix('checklist')->name('checklist.')->group(function () {
    Route::get('/', [Admin\ChecklistController::class, 'index'])->name('index');
    Route::post('/refresh', [Admin\ChecklistController::class, 'refresh'])->name('refresh');
    Route::post('/{task}/toggle', [Admin\ChecklistController::class, 'toggle'])->name('toggle');
});
