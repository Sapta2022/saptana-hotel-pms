<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 2: billing, invoices, payments, messages, exports. Loaded inside the /admin group (auth, name prefix admin.).
Route::middleware('role:'.Access::roles('billing'))->group(function () {
    Route::get('/billing', [Admin\BillingController::class, 'index'])->name('billing.index');
    Route::get('/payments', [Admin\BillingController::class, 'payments'])->name('payments.index');
    Route::post('/reservations/{reservation}/payments', [Admin\BillingController::class, 'recordPayment'])->name('payments.record');
    Route::post('/reservations/{reservation}/invoice', [Admin\BillingController::class, 'issueInvoice'])->name('invoices.issue');
    Route::get('/invoices/{invoice}', [Admin\BillingController::class, 'showInvoice'])->name('invoices.show');
    Route::post('/invoices/{invoice}/void', [Admin\BillingController::class, 'voidInvoice'])->name('invoices.void');
    Route::get('/export/invoices.csv', [Admin\ExportController::class, 'invoices'])->name('export.invoices');
    Route::get('/export/payments.csv', [Admin\ExportController::class, 'payments'])->name('export.payments');
});

Route::middleware('role:'.Access::roles('reservations'))->get('/export/reservations.csv', [Admin\ExportController::class, 'reservations'])->name('export.reservations');
Route::middleware('role:'.Access::roles('guests'))->get('/export/guests.csv', [Admin\ExportController::class, 'guests'])->name('export.guests');

Route::middleware('role:'.Access::roles('messages'))->group(function () {
    Route::get('/messages', [Admin\MessageController::class, 'index'])->name('messages.index');
    Route::post('/reservations/{reservation}/message', [Admin\MessageController::class, 'send'])->name('messages.send');
    Route::get('/reservations/{reservation}/whatsapp/{template}', [Admin\MessageController::class, 'whatsapp'])->name('messages.whatsapp');
});
