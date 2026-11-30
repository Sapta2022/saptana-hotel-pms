<?php

use App\Http\Controllers\Admin;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

// Phase 7: staff, roster, attendance, leave, payroll. Loaded inside the /admin group.

// Self-service for any signed-in staff member (used by the staff app).
Route::post('/me/clock-in', [Admin\ClockController::class, 'in'])->name('me.clock-in');
Route::post('/me/clock-out', [Admin\ClockController::class, 'out'])->name('me.clock-out');
Route::post('/me/leave', [Admin\LeaveController::class, 'store'])->name('me.leave');
Route::post('/me/leave/{leave}/cancel', [Admin\LeaveController::class, 'cancel'])->name('me.leave.cancel');

Route::middleware('role:'.Access::roles('hr'))->prefix('hr')->name('hr.')->group(function () {
    Route::get('/', [Admin\HrController::class, 'index'])->name('index');
    Route::post('/location', [Admin\HrController::class, 'location'])->name('location');
    Route::get('/roster', [Admin\HrController::class, 'roster'])->name('roster');
    Route::post('/roster', [Admin\HrController::class, 'saveRoster'])->name('roster.save');
    Route::post('/roster/copy', [Admin\HrController::class, 'copyRoster'])->name('roster.copy');
    Route::get('/attendance', [Admin\HrController::class, 'attendance'])->name('attendance');
    Route::post('/attendance', [Admin\HrController::class, 'addRecord'])->name('attendance.add');
    Route::post('/attendance/{record}/correct', [Admin\HrController::class, 'correct'])->name('attendance.correct');
    Route::get('/leave', [Admin\LeaveController::class, 'index'])->name('leave');
    Route::post('/leave/{leave}/decide', [Admin\LeaveController::class, 'decide'])->name('leave.decide');
});

Route::middleware('role:'.Access::roles('payroll'))->get('/payroll', [Admin\PayrollController::class, 'index'])->name('payroll.index');
