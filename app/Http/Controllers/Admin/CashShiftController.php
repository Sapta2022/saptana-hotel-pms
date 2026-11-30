<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashShift;
use App\Models\Payment;
use App\Support\Activity;
use Illuminate\Http\Request;

class CashShiftController extends Controller
{
    public function index()
    {
        $mine = CashShift::query()->where('user_id', auth()->id())->whereNull('closed_at')->first();

        return view('admin.cash.index', [
            'mine' => $mine, 'mineExpected' => $mine ? self::expected($mine) : null,
            'open' => CashShift::query()->with('user')->whereNull('closed_at')->get(),
            'history' => CashShift::query()->with('user')->whereNotNull('closed_at')->orderByDesc('closed_at')->paginate(15),
        ]);
    }

    public function open(Request $r)
    {
        $d = $r->validate(['opening_cash' => 'required|numeric|min:0']);
        if (CashShift::query()->where('user_id', auth()->id())->whereNull('closed_at')->exists()) {
            return back()->with('err', 'You already have an open shift.');
        }
        $s = CashShift::create(['user_id' => auth()->id(), 'opened_at' => now(), 'opening_cash' => $d['opening_cash']]);
        Activity::log('cash.shift_opened', $s, 'Shift opened with '.\App\Support\Money::inr($d['opening_cash']));

        return back()->with('ok', 'Shift opened. Cash you record now is counted in this shift.');
    }

    public function close(Request $r, CashShift $shift)
    {
        abort_unless($shift->user_id === auth()->id() || auth()->user()->hasRole('manager'), 403);
        abort_if($shift->closed_at, 422);
        $d = $r->validate(['counted_cash' => 'required|numeric|min:0', 'note' => 'nullable|string|max:300']);
        $expected = self::expected($shift);
        $diff = round($d['counted_cash'] - $expected, 2);
        $shift->update(['closed_at' => now(), 'expected_cash' => $expected, 'counted_cash' => $d['counted_cash'], 'difference' => $diff, 'note' => $d['note'] ?? null]);
        Activity::log('cash.shift_closed', $shift, 'Shift closed, difference '.\App\Support\Money::inr($diff));
        if (abs($diff) > 0.009) {
            Activity::notify('Cash shift difference', ($diff > 0 ? 'Over ' : 'Short ').\App\Support\Money::inr(abs($diff)).' - '.auth()->user()->name, '/admin/cash/'.$shift->id, 'manager');
        }

        return redirect()->route('admin.cash.show', $shift)->with('ok', 'Shift closed.');
    }

    public function show(CashShift $shift)
    {
        $payments = Payment::query()->with('reservation.guest')->where('cash_shift_id', $shift->id)->where('status', 'paid')->orderBy('paid_at')->get();

        return view('admin.cash.show', ['s' => $shift->load('user'), 'payments' => $payments, 'expected' => $shift->closed_at ? $shift->expected_cash : self::expected($shift)]);
    }

    /** Opening cash plus cash taken minus cash refunded during the shift. */
    public static function expected(CashShift $s): float
    {
        $p = Payment::query()->where('cash_shift_id', $s->id)->where('status', 'paid')->where('method', 'cash');
        $in = (float) (clone $p)->where('type', '!=', 'refund')->sum('amount');
        $out = (float) (clone $p)->where('type', 'refund')->sum('amount');

        return round((float) $s->opening_cash + $in - $out, 2);
    }
}
