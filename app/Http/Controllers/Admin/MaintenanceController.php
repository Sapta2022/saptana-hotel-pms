<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceTicket;
use App\Models\Room;
use App\Models\User;
use App\Services\MaintenanceService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MaintenanceController extends Controller
{
    public function index(Request $r)
    {
        $status = $r->input('status', 'active');
        $tickets = MaintenanceTicket::query()->with(['room', 'reporter', 'assignee'])
            ->when($status === 'active', fn ($q) => $q->where('status', '!=', 'resolved'))
            ->when($status === 'resolved', fn ($q) => $q->where('status', 'resolved'))
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->latest('id')->paginate(20)->withQueryString();

        return view('admin.maintenance.index', [
            'tickets' => $tickets, 'status' => $status, 'rooms' => Room::query()->where('active', true)->orderBy('number')->get(),
            'staff' => User::query()->where('hotel_id', Tenant::id())->where('role', 'maintenance')->where('active', true)->orderBy('name')->get(),
            'blocked' => Room::query()->where('status', 'out_of_order')->orderBy('number')->get(),
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['title' => 'required|string|max:150', 'description' => 'nullable|string|max:1000', 'room_id' => 'nullable|integer', 'area' => 'nullable|string|max:60',
            'priority' => 'required|in:'.implode(',', array_keys(MaintenanceService::PRIORITIES)), 'blocks_room' => 'nullable|boolean', 'assigned_to' => 'nullable|integer',
            'photo' => 'nullable|image|max:5120']);
        $d['blocks_room'] = $r->boolean('blocks_room');
        if ($r->hasFile('photo')) {
            $d['photo_path'] = $r->file('photo')->store('maintenance', 'local');
        }
        try {
            $t = MaintenanceService::report($d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Ticket logged'.($t->blocks_room ? ' and room '.$t->room->number.' taken out of order' : '').'.');
    }

    public function assign(Request $r, MaintenanceTicket $ticket)
    {
        $d = $r->validate(['assigned_to' => 'nullable|integer']);
        MaintenanceService::assign($ticket, $d['assigned_to'] ?? null);

        return back()->with('ok', 'Ticket assigned.');
    }

    public function start(MaintenanceTicket $ticket)
    {
        return $this->guard(fn () => MaintenanceService::start($ticket), 'Marked in progress.');
    }

    public function resolve(Request $r, MaintenanceTicket $ticket)
    {
        $d = $r->validate(['resolution' => 'required|string|max:300']);

        return $this->guard(fn () => MaintenanceService::resolve($ticket, $d['resolution']), 'Ticket resolved.'.($ticket->blocks_room ? ' The room is back in service and has a cleaning task.' : ''));
    }

    public function reopen(MaintenanceTicket $ticket)
    {
        abort_unless(auth()->user()->hasRole('manager'), 403);
        MaintenanceService::reopen($ticket);

        return back()->with('ok', 'Ticket reopened.');
    }

    public function photo(MaintenanceTicket $ticket)
    {
        abort_unless($ticket->photo_path && Storage::disk('local')->exists($ticket->photo_path), 404);

        return Storage::disk('local')->response($ticket->photo_path);
    }

    private function guard(callable $fn, string $ok)
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', $ok);
    }
}
