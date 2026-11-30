<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Services\LeaveService;
use App\Services\RosterService;
use Illuminate\Http\Request;
use RuntimeException;

class LeaveController extends Controller
{
    /** Manager: decide on requests, see balances. */
    public function index()
    {
        return view('admin.hr.leave', [
            'pending' => LeaveRequest::query()->with('user')->where('status', 'pending')->orderBy('from_date')->get(),
            'recent' => LeaveRequest::query()->with('user')->where('status', '!=', 'pending')->orderByDesc('from_date')->limit(40)->get(),
            'staff' => RosterService::staff(),
        ]);
    }

    public function decide(Request $r, LeaveRequest $leave)
    {
        $d = $r->validate(['decision' => 'required|in:approved,rejected']);
        try {
            LeaveService::decide($leave->load('user'), $d['decision'], $r->user(), $r->boolean('as_unpaid'));
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Leave '.$d['decision'].'.');
    }

    /** Any signed-in staff member: ask for leave. */
    public function store(Request $r)
    {
        $d = $r->validate(['from_date' => 'required|date', 'to_date' => 'required|date', 'type' => 'required|in:'.implode(',', array_keys(LeaveService::TYPES)), 'reason' => 'nullable|string|max:300']);
        try {
            LeaveService::request($r->user(), $d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Leave requested. Your manager has been told.');
    }

    public function cancel(Request $r, LeaveRequest $leave)
    {
        try {
            LeaveService::cancel($leave, $r->user());
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Leave request removed.');
    }
}
