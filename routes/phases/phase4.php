<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 4: folio, split bills, company accounts, cash shifts, night audit, reports. Loaded inside the /admin group.
Route::middleware('role:'.Access::roles('billing'))->group(function () {
    Route::get('/reservations/{reservation}/folio', [Admin\FolioController::class, 'show'])->name('folio.show');
    Route::post('/reservations/{reservation}/folio', [Admin\FolioController::class, 'post'])->name('folio.post');
    Route::post('/reservations/{reservation}/folio/room-split', [Admin\FolioController::class, 'roomSplit'])->name('folio.room-split');
    Route::post('/reservations/{reservation}/folio/invoice/{split}', [Admin\FolioController::class, 'invoice'])->whereNumber('split')->name('folio.invoice');
    Route::post('/folio-items/{item}/void', [Admin\FolioController::class, 'void'])->name('folio.void');
    Route::post('/folio-items/{item}/move', [Admin\FolioController::class, 'move'])->name('folio.move');

    Route::get('/cash', [Admin\CashShiftController::class, 'index'])->name('cash.index');
    Route::post('/cash/open', [Admin\CashShiftController::class, 'open'])->name('cash.open');
    Route::get('/cash/{shift}', [Admin\CashShiftController::class, 'show'])->whereNumber('shift')->name('cash.show');
    Route::post('/cash/{shift}/close', [Admin\CashShiftController::class, 'close'])->whereNumber('shift')->name('cash.close');

    Route::get('/company-accounts', [Admin\CompanyAccountController::class, 'index'])->name('company-accounts.index');
    Route::get('/company-accounts/{company}', [Admin\CompanyAccountController::class, 'show'])->name('company-accounts.show');
    Route::post('/company-accounts/{company}/settle', [Admin\CompanyAccountController::class, 'settle'])->name('company-accounts.settle');
});

Route::middleware('role:'.Access::roles('audit'))->group(function () {
    Route::get('/night-audit', [Admin\NightAuditController::class, 'index'])->name('audit.index');
    Route::post('/night-audit', [Admin\NightAuditController::class, 'run'])->name('audit.run');
    Route::get('/night-audit/{audit}', [Admin\NightAuditController::class, 'show'])->whereNumber('audit')->name('audit.show');
    Route::post('/night-audit/{audit}/reopen', [Admin\NightAuditController::class, 'reopen'])->name('audit.reopen');
});

Route::middleware('role:'.Access::roles('reports'))->get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
