<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\StaffAppController;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

/* ---------- Public website and booking engine ---------- */
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/rooms', [PublicController::class, 'rooms'])->name('rooms');
Route::get('/offers', [PublicController::class, 'offers'])->name('offers');
Route::get('/contact', [PublicController::class, 'contact'])->name('contact');
Route::get('/book/{slug}', [PublicController::class, 'book'])->name('book');
Route::get('/quote', [PublicController::class, 'quote'])->name('quote');
Route::post('/book', [PublicController::class, 'store'])->name('book.store');
Route::get('/booking/{reference}', [PublicController::class, 'confirmed'])->name('confirmed');
Route::get('/my-booking', [PublicController::class, 'manage'])->name('manage');
Route::post('/my-booking/{reference}/cancel', [PublicController::class, 'cancel'])->name('cancel');
// Online payment, Razorpay webhook and the guest's signed invoice link
Route::get('/pay/{reference}', [\App\Http\Controllers\PaymentController::class, 'show'])->name('pay.show');
Route::post('/pay/{reference}/start', [\App\Http\Controllers\PaymentController::class, 'start'])->name('pay.start');
Route::post('/pay/{reference}/verify', [\App\Http\Controllers\PaymentController::class, 'verify'])->name('pay.verify');
Route::post('/pay/{reference}/demo', [\App\Http\Controllers\PaymentController::class, 'demo'])->name('pay.demo');
Route::post('/pay/{reference}/hotel', [\App\Http\Controllers\PaymentController::class, 'payAtHotel'])->name('pay.hotel');
Route::post('/webhooks/razorpay', [\App\Http\Controllers\PaymentController::class, 'webhook'])->name('webhooks.razorpay');
Route::get('/invoice/{invoice}/view', [Admin\BillingController::class, 'publicInvoice'])->middleware('signed')->name('invoice.public');
Route::get('/invoice/{invoice}/pdf', [Admin\PdfController::class, 'publicInvoice'])->middleware('signed')->name('invoice.public.pdf');
// Channel endpoints: an iCal calendar per room type, and a booking webhook (the token in the link is the password)
Route::get('/ical/{token}.ics', [\App\Http\Controllers\DistributionController::class, 'ical'])->where('token', '[A-Za-z0-9]+')->name('ical.export');
Route::post('/webhooks/channel/{token}', [\App\Http\Controllers\DistributionController::class, 'webhook'])->where('token', '[A-Za-z0-9]+')->name('webhooks.channel');
Route::get('/manifest.webmanifest', [StaffAppController::class, 'manifest'])->name('manifest');

/* ---------- Sign in ---------- */
Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

/* ---------- Staff app (installable on a phone) ---------- */
Route::middleware('auth')->prefix('staff')->group(function () {
    Route::get('/', [StaffAppController::class, 'index'])->name('staff.app');
    Route::get('/alerts', [StaffAppController::class, 'alerts'])->name('staff.alerts');
    Route::post('/read/{notification}', [StaffAppController::class, 'read'])->name('staff.read');
    Route::post('/push', [StaffAppController::class, 'subscribe'])->name('staff.push');
});

/* ---------- Back office ---------- */
Route::middleware(['auth', 'plan'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('/switch-hotel', [AuthController::class, 'switchHotel'])->name('switch');

    Route::middleware('role:'.Access::roles('dashboard'))->get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::middleware('role:'.Access::roles('reservations'))->group(function () {
        Route::get('/quote', [PublicController::class, 'quote'])->name('quote');
        Route::get('/reservations', [Admin\ReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservations/create', [Admin\ReservationController::class, 'create'])->name('reservations.create');
        Route::post('/reservations', [Admin\ReservationController::class, 'store'])->name('reservations.store');
        Route::get('/reservations/{reservation}', [Admin\ReservationController::class, 'show'])->name('reservations.show');
        Route::put('/reservations/{reservation}', [Admin\ReservationController::class, 'update'])->name('reservations.update');
        Route::post('/reservations/{reservation}/confirm', [Admin\ReservationController::class, 'confirm'])->name('reservations.confirm');
        Route::post('/reservations/{reservation}/cancel', [Admin\ReservationController::class, 'cancel'])->name('reservations.cancel');
        Route::post('/reservations/{reservation}/no-show', [Admin\ReservationController::class, 'noShow'])->name('reservations.noshow');
    });

    Route::middleware('role:'.Access::roles('roomchart'))->group(function () {
        Route::get('/chart', [Admin\ChartController::class, 'index'])->name('chart');
        Route::post('/chart/move', [Admin\ChartController::class, 'move'])->name('chart.move')->middleware('role:'.Access::roles('reservations'));
    });

    Route::middleware('role:'.Access::roles('setup'))->group(function () {
        Route::get('/setup', [Admin\SetupController::class, 'index'])->name('setup.index');
        Route::put('/setup', [Admin\SetupController::class, 'update'])->name('setup.update');
    });
    Route::middleware('role:'.Access::roles('rates'))->get('/rates', [Admin\SetupController::class, 'rates'])->name('rates.index');

    // Phase files add their own routes here.
    foreach (glob(base_path('routes/phases/*.php')) as $file) {
        require $file;
    }

    // Generic list/create/edit/delete screens (permission is checked per resource).
    Route::get('/r/{resource}', [Admin\ResourceController::class, 'index'])->name('resource.index');
    Route::get('/r/{resource}/create', [Admin\ResourceController::class, 'create'])->name('resource.create');
    Route::post('/r/{resource}', [Admin\ResourceController::class, 'store'])->name('resource.store');
    Route::get('/r/{resource}/{id}/edit', [Admin\ResourceController::class, 'edit'])->name('resource.edit');
    Route::put('/r/{resource}/{id}', [Admin\ResourceController::class, 'update'])->name('resource.update');
    Route::delete('/r/{resource}/{id}', [Admin\ResourceController::class, 'destroy'])->name('resource.destroy');
});
