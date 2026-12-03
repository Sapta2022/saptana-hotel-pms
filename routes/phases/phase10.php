<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 10: departments and their workspaces, laundry, store, purchase, stock requests, expenses. Loaded inside the /admin group.
Route::get('/portal/{profile}', [Admin\PortalController::class, 'show'])->name('portal');

// Departments and staff logins. The controller lets owner, managers, HR and department heads in; heads see only their own team.
Route::prefix('departments')->name('departments.')->group(function () {
    Route::get('/', [Admin\DepartmentController::class, 'index'])->name('index');
    Route::post('/', [Admin\DepartmentController::class, 'store'])->name('store');
    Route::put('/{department}', [Admin\DepartmentController::class, 'update'])->name('update');
    Route::delete('/{department}', [Admin\DepartmentController::class, 'destroy'])->name('destroy');
    Route::post('/{department}/users', [Admin\DepartmentController::class, 'addUser'])->name('users.add');
    Route::get('/users/{id}', [Admin\DepartmentController::class, 'editUser'])->whereNumber('id')->name('user');
    Route::put('/users/{id}', [Admin\DepartmentController::class, 'updateUser'])->whereNumber('id')->name('user.save');
});

Route::middleware('role:'.Access::roles('laundry'))->prefix('laundry')->name('laundry.')->group(function () {
    Route::get('/', [Admin\LaundryController::class, 'index'])->name('index');
    Route::get('/new', [Admin\LaundryController::class, 'create'])->name('create');
    Route::post('/', [Admin\LaundryController::class, 'store'])->name('store');
    Route::get('/{order}', [Admin\LaundryController::class, 'show'])->whereNumber('order')->name('show');
    Route::get('/{order}/slip', [Admin\LaundryController::class, 'slip'])->whereNumber('order')->name('slip');
    Route::post('/{order}/advance/{to}', [Admin\LaundryController::class, 'advance'])->whereNumber('order')->whereIn('to', ['washing', 'ready', 'delivered'])->name('advance');
    Route::post('/{order}/charge', [Admin\LaundryController::class, 'charge'])->whereNumber('order')->name('charge');
    Route::post('/{order}/cancel', [Admin\LaundryController::class, 'cancel'])->whereNumber('order')->name('cancel');
});

Route::middleware('role:'.Access::roles('inventory'))->prefix('stock')->name('stock.')->group(function () {
    Route::get('/', [Admin\StockController::class, 'index'])->name('index');
    Route::get('/{item}', [Admin\StockController::class, 'show'])->whereNumber('item')->name('show');
    Route::post('/{item}/move', [Admin\StockController::class, 'move'])->whereNumber('item')->name('move');
});

Route::middleware('role:'.Access::roles('purchase'))->prefix('purchase')->name('purchase.')->group(function () {
    Route::get('/', [Admin\PurchaseController::class, 'index'])->name('index');
    Route::get('/new', [Admin\PurchaseController::class, 'create'])->name('create');
    Route::post('/', [Admin\PurchaseController::class, 'store'])->name('store');
    Route::get('/{order}', [Admin\PurchaseController::class, 'show'])->whereNumber('order')->name('show');
    Route::post('/{order}/receive', [Admin\PurchaseController::class, 'receive'])->whereNumber('order')->name('receive');
    Route::post('/{order}/cancel', [Admin\PurchaseController::class, 'cancel'])->whereNumber('order')->name('cancel');
});

Route::middleware('role:'.Access::roles('requisitions'))->prefix('requests')->name('requests.')->group(function () {
    Route::get('/', [Admin\StockRequestController::class, 'index'])->name('index');
    Route::post('/', [Admin\StockRequestController::class, 'store'])->name('store');
    Route::post('/{req}/issue', [Admin\StockRequestController::class, 'issue'])->whereNumber('req')->name('issue');
    Route::post('/{req}/reject', [Admin\StockRequestController::class, 'reject'])->whereNumber('req')->name('reject');
});

Route::middleware('role:'.Access::roles('expenses'))->get('/expenses', [Admin\PortalController::class, 'expenses'])->name('expenses.index');
