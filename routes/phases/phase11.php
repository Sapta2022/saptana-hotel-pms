<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 11: banquets and events, spa, supplier payments, recipe costing and PDF documents. Loaded inside the /admin group.
Route::middleware('role:'.Access::roles('banquet'))->prefix('banquets')->name('banquet.')->group(function () {
    Route::get('/', [Admin\BanquetController::class, 'index'])->name('index');
    Route::get('/new', [Admin\BanquetController::class, 'create'])->name('create');
    Route::post('/', [Admin\BanquetController::class, 'store'])->name('store');
    Route::get('/{event}', [Admin\BanquetController::class, 'show'])->whereNumber('event')->name('show');
    Route::get('/{event}/edit', [Admin\BanquetController::class, 'edit'])->whereNumber('event')->name('edit');
    Route::put('/{event}', [Admin\BanquetController::class, 'update'])->whereNumber('event')->name('update');
    Route::post('/{event}/status/{to}', [Admin\BanquetController::class, 'status'])->whereNumber('event')->whereIn('to', ['enquiry', 'tentative', 'confirmed', 'completed', 'cancelled'])->name('status');
    Route::post('/{event}/pay', [Admin\BanquetController::class, 'pay'])->whereNumber('event')->name('pay');
    Route::post('/{event}/invoice', [Admin\BanquetController::class, 'invoice'])->whereNumber('event')->name('invoice');
    Route::get('/{event}/pdf', [Admin\BanquetController::class, 'pdf'])->whereNumber('event')->name('pdf');
});

Route::middleware('role:'.Access::roles('spa'))->prefix('spa')->name('spa.')->group(function () {
    Route::get('/', [Admin\SpaController::class, 'index'])->name('index');
    Route::get('/new', [Admin\SpaController::class, 'create'])->name('create');
    Route::post('/', [Admin\SpaController::class, 'store'])->name('store');
    Route::get('/{booking}', [Admin\SpaController::class, 'show'])->whereNumber('booking')->name('show');
    Route::post('/{booking}/status/{to}', [Admin\SpaController::class, 'status'])->whereNumber('booking')->whereIn('to', ['booked', 'in_progress', 'completed', 'cancelled', 'no_show'])->name('status');
    Route::post('/{booking}/charge', [Admin\SpaController::class, 'charge'])->whereNumber('booking')->name('charge');
});

Route::middleware('role:'.Access::roles('payables'))->prefix('payables')->name('payables.')->group(function () {
    Route::get('/', [Admin\PayablesController::class, 'index'])->name('index');
    Route::get('/supplier/{supplier}', [Admin\PayablesController::class, 'supplier'])->whereNumber('supplier')->name('supplier');
    Route::post('/supplier/{supplier}/bill', [Admin\PayablesController::class, 'bill'])->whereNumber('supplier')->name('bill');
    Route::post('/supplier/{supplier}/pay', [Admin\PayablesController::class, 'pay'])->whereNumber('supplier')->name('pay');
    Route::get('/supplier/{supplier}/statement', [Admin\PayablesController::class, 'pdf'])->whereNumber('supplier')->name('statement');
    Route::post('/bill/{bill}/cancel', [Admin\PayablesController::class, 'cancelBill'])->whereNumber('bill')->name('bill.cancel');
});

Route::middleware('role:'.Access::roles('recipes'))->prefix('recipes')->name('recipes.')->group(function () {
    Route::get('/', [Admin\RecipeController::class, 'index'])->name('index');
    Route::get('/{item}', [Admin\RecipeController::class, 'edit'])->whereNumber('item')->name('edit');
    Route::post('/{item}', [Admin\RecipeController::class, 'save'])->whereNumber('item')->name('save');
    Route::post('/{item}/produce', [Admin\RecipeController::class, 'produce'])->whereNumber('item')->name('produce');
});

// PDFs: guest invoice and purchase order. Same access as the screens they belong to.
Route::middleware('role:'.Access::roles('billing'))->get('/invoice/{invoice}/pdf', [Admin\PdfController::class, 'invoice'])->whereNumber('invoice')->name('invoice.pdf');
Route::middleware('role:'.Access::roles('purchase'))->get('/purchase/{order}/pdf', [Admin\PdfController::class, 'purchaseOrder'])->whereNumber('order')->name('purchase.pdf');
