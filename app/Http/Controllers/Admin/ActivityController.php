<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $r)
    {
        $q = ActivityLog::query()->where('hotel_id', Tenant::id())->orderByDesc('id');
        if ($r->filled('user_id')) {
            $q->where('user_id', $r->input('user_id'));
        }
        if ($r->filled('q')) {
            $q->where(fn ($w) => $w->where('action', 'like', '%'.$r->input('q').'%')->orWhere('summary', 'like', '%'.$r->input('q').'%'));
        }
        if ($r->filled('date')) {
            $q->whereDate('created_at', $r->input('date'));
        }

        return view('admin.activity', [
            'rows' => $q->paginate(40)->withQueryString(),
            'users' => User::query()->where('hotel_id', Tenant::id())->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
