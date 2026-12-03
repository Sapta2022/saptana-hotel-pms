<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\CashShift;
use App\Models\Expense;
use App\Models\HousekeepingTask;
use App\Models\LaundryOrder;
use App\Models\LeaveRequest;
use App\Models\LostFoundItem;
use App\Models\MaintenanceTicket;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\StaffNotification;
use App\Models\StockItem;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\OrderService;
use App\Services\ReportService;
use App\Services\StockService;

/**
 * Each department's own home screen: its numbers, its work queue and its shortcuts.
 * Everything is read for the hotel currently open, so the same department in two hotels shows two different screens.
 */
class Portal
{
    /** title, accent colour, one-line purpose, shortcuts [label, route name, module] */
    public static function meta(string $profile): array
    {
        return [
            'manager' => ['Management workspace', '#0f4c5c', 'Everything in the hotel at a glance.', [['New booking', 'admin.reservations.create', 'reservations'], ['Room chart', 'admin.chart', 'roomchart'], ['Reports', 'admin.reports.index', 'reports'], ['Departments & logins', 'admin.departments.index', 'departments']]],
            'front_desk' => ['Front office workspace', '#0f4c5c', 'Arrivals, departures, bills and the room chart.', [['New booking', 'admin.reservations.create', 'reservations'], ['Room chart', 'admin.chart', 'roomchart'], ['Billing & folios', 'admin.billing.index', 'billing'], ['Laundry', 'admin.laundry.index', 'laundry']]],
            'housekeeping' => ['Housekeeping workspace', '#2e7d32', 'Rooms to clean, inspect and hand back.', [['Housekeeping board', 'admin.housekeeping.index', 'housekeeping'], ['Room chart', 'admin.chart', 'roomchart'], ['Lost & found', 'admin.lostfound.index', 'housekeeping'], ['Request supplies', 'admin.requests.index', 'requisitions']]],
            'waiter' => ['Restaurant workspace', '#b45309', 'Tables, room service and bills.', [['Orders', 'admin.pos.index', 'pos'], ['Kitchen screen', 'admin.pos.kitchen', 'pos'], ['Menu availability', 'admin.pos.menu', 'pos']]],
            'kitchen' => ['Kitchen workspace', '#c2410c', 'Orders to cook and dishes to switch off.', [['Kitchen screen', 'admin.pos.kitchen', 'pos'], ['Menu availability', 'admin.pos.menu', 'pos'], ['Recipe costing', 'admin.recipes.index', 'recipes'], ['Request supplies', 'admin.requests.index', 'requisitions']]],
            'laundry' => ['Laundry workspace', '#0369a1', 'Guest clothes, outside customers and hotel linen.', [['New laundry order', 'admin.laundry.create', 'laundry'], ['Laundry orders', 'admin.laundry.index', 'laundry'], ['Price list', 'admin.resource.index', 'laundry', ['laundry-prices']], ['Request supplies', 'admin.requests.index', 'requisitions']]],
            'maintenance' => ['Maintenance workspace', '#7c3aed', 'Repair tickets and blocked rooms.', [['Tickets', 'admin.maintenance.index', 'maintenance'], ['Request spares', 'admin.requests.index', 'requisitions']]],
            'accountant' => ['Accounts workspace', '#1d4ed8', 'Money in, money out, closing the day.', [['Billing & folios', 'admin.billing.index', 'billing'], ['Cash shifts', 'admin.cash.index', 'billing'], ['Night audit', 'admin.audit.index', 'audit'], ['Expenses', 'admin.expenses.index', 'expenses'], ['Supplier payments', 'admin.payables.index', 'payables'], ['Banquet events', 'admin.banquet.index', 'banquet'], ['Reports', 'admin.reports.index', 'reports']]],
            'hr' => ['HR & admin workspace', '#be185d', 'People, attendance, leave and payroll.', [['Staff & HR', 'admin.hr.index', 'hr'], ['Roster', 'admin.hr.roster', 'hr'], ['Attendance', 'admin.hr.attendance', 'hr'], ['Leave', 'admin.hr.leave', 'hr'], ['Payroll', 'admin.payroll.index', 'payroll'], ['Departments & logins', 'admin.departments.index', 'departments']]],
            'store' => ['Store & purchase workspace', '#4d7c0f', 'Stock in the store, orders to suppliers, items for departments.', [['Stock', 'admin.stock.index', 'inventory'], ['Stock requests', 'admin.requests.index', 'requisitions'], ['Purchase orders', 'admin.purchase.index', 'purchase'], ['Suppliers', 'admin.resource.index', 'purchase', ['suppliers']], ['Supplier payments', 'admin.payables.index', 'payables'], ['Recipe costing', 'admin.recipes.index', 'recipes']]],
            'spa' => ['Spa workspace', '#0f766e', 'Treatments, therapists and the day schedule.', [['Day schedule', 'admin.spa.index', 'spa'], ['New booking', 'admin.spa.create', 'spa'], ['Treatments & prices', 'admin.resource.index', 'spa', ['spa-treatments']], ['Request supplies', 'admin.requests.index', 'requisitions']]],
            'banquet' => ['Banquets & events workspace', '#9d174d', 'Enquiries, hall bookings, quotations and event payments.', [['New enquiry', 'admin.banquet.create', 'banquet'], ['Events', 'admin.banquet.index', 'banquet'], ['Halls', 'admin.resource.index', 'banquet', ['banquet-halls']], ['Request supplies', 'admin.requests.index', 'requisitions']]],
            'staff' => ['My workspace', '#475569', 'Your shift, alerts and leave.', [['Staff app', 'staff.app', 'dashboard']]],
        ][$profile] ?? ['Workspace', '#475569', '', []];
    }

    private static function rows($items, callable $fn): array
    {
        return $items->map($fn)->values()->all();
    }

    public static function data(string $profile, User $user): array
    {
        $today = today()->toDateString();
        $stats = [];
        $lists = [];

        switch ($profile) {
            case 'housekeeping':
                $open = HousekeepingTask::query()->with('room')->whereIn('status', ['pending', 'in_progress'])->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 else 2 end")->orderBy('id')->get();
                $stats = ['Rooms to clean' => Room::query()->where('status', 'dirty')->count(), 'Waiting inspection' => Room::query()->where('status', 'clean')->count(), 'Ready (inspected)' => Room::query()->where('status', 'inspected')->count(),
                    'Open tasks' => $open->count(), 'My tasks' => $open->where('assigned_to', $user->id)->count(), 'Lost & found open' => LostFoundItem::query()->where('status', 'stored')->count()];
                $lists[] = ['Cleaning queue', self::rows($open->take(12), fn ($t) => ['title' => 'Room '.$t->room?->number.' - '.$t->type, 'sub' => $t->status.($t->assigned_to === $user->id ? ' - yours' : ''), 'url' => route('admin.housekeeping.index'), 'badge' => $t->priority]), 'Nothing to clean right now.'];
                break;

            case 'waiter':
            case 'kitchen':
                $live = Order::query()->with(['room', 'items'])->whereIn('status', OrderService::LIVE)->latest('id')->get();
                $stats = ['Open orders' => $live->count(), 'With the kitchen' => $live->where('status', 'sent')->count(), 'Ready to serve' => $live->where('status', 'ready')->count(), 'Served, not billed' => $live->where('status', 'served')->count(),
                    'Sales today' => Money::inr((float) Order::query()->where('status', 'billed')->whereDate('billed_at', today())->sum('total')), 'Dishes switched off' => MenuItem::query()->where('available', false)->count()];
                $focus = $profile === 'kitchen' ? $live->whereIn('status', ['sent', 'ready']) : $live;
                $lists[] = [$profile === 'kitchen' ? 'Orders to cook / ready' : 'Live orders', self::rows($focus->take(14), fn ($o) => ['title' => ($o->room ? 'Room '.$o->room->number : ($o->table_label ?: OrderService::TYPES[$o->type])).' - '.$o->number,
                    'sub' => $o->items->sum('quantity').' item(s)', 'url' => route($profile === 'kitchen' ? 'admin.pos.kitchen' : 'admin.pos.show', $profile === 'kitchen' ? [] : $o), 'badge' => $o->status]), 'No open orders.'];
                break;

            case 'laundry':
                $o = LaundryOrder::query()->with('room')->whereIn('status', ['received', 'washing', 'ready'])->orderBy('due_at')->get();
                $stats = ['Received' => $o->where('status', 'received')->count(), 'Washing' => $o->where('status', 'washing')->count(), 'Ready to deliver' => $o->where('status', 'ready')->count(),
                    'Overdue' => $o->filter(fn ($x) => $x->due_at && $x->due_at->isPast())->count(), 'Billed today' => Money::inr((float) LaundryOrder::query()->where('charged', true)->whereDate('created_at', today())->sum('total'))];
                $lists[] = ['In the laundry', self::rows($o->take(14), fn ($x) => ['title' => $x->number.' - '.($x->room ? 'Room '.$x->room->number : ($x->customer_name ?: 'Hotel linen')), 'sub' => 'due '.$x->due_at?->format('d M H:i'), 'url' => route('admin.laundry.show', $x), 'badge' => $x->status]), 'Nothing in the laundry.'];
                break;

            case 'spa':
                $b = \App\Models\SpaBooking::query()->with(['treatment', 'therapist', 'room'])->whereDate('starts_at', today())->orderBy('starts_at')->get();
                $stats = ['Booked today' => $b->whereIn('status', ['booked', 'in_progress', 'completed'])->count(), 'In session' => $b->where('status', 'in_progress')->count(), 'Still to come' => $b->where('status', 'booked')->count(),
                    'Revenue today' => Money::inr((float) $b->where('status', 'completed')->sum('total')), 'Unbilled sessions' => \App\Models\SpaBooking::query()->whereIn('status', ['booked', 'in_progress'])->where('charged', false)->whereDate('starts_at', '<=', today())->count()];
                $lists[] = ['Today\'s schedule', self::rows($b->take(16), fn ($x) => ['title' => $x->starts_at->format('H:i').' '.($x->treatment?->name), 'sub' => ($x->therapist?->name ?? 'unassigned').' - '.($x->room ? 'Room '.$x->room->number : $x->customer_name), 'url' => route('admin.spa.show', $x), 'badge' => $x->status]), 'No bookings today.'];
                break;

            case 'banquet':
                $ev = \App\Models\BanquetEvent::query()->with('hall')->whereIn('status', ['enquiry', 'tentative', 'confirmed'])->where('event_date', '>=', $today)->orderBy('event_date')->get();
                $stats = ['Open enquiries' => $ev->where('status', 'enquiry')->count(), 'Tentative (hall held)' => $ev->where('status', 'tentative')->count(), 'Confirmed ahead' => $ev->where('status', 'confirmed')->count(),
                    'Events this month' => \App\Models\BanquetEvent::query()->whereIn('status', ['confirmed', 'completed'])->whereBetween('event_date', [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()])->count(),
                    'Balance to collect' => Money::inr((float) \App\Models\BanquetEvent::query()->whereIn('status', ['confirmed', 'completed'])->get()->sum(fn ($e) => max($e->balance(), 0)))];
                $lists[] = ['Coming up', self::rows($ev->take(14), fn ($e) => ['title' => $e->number.' - '.$e->client_name, 'sub' => $e->event_date->format('D d M').' '.$e->start_time.' - '.($e->hall?->name ?? 'no hall').' - '.$e->guests.' guests', 'url' => route('admin.banquet.show', $e), 'badge' => $e->status]), 'No events coming up.'];
                break;

            case 'maintenance':
                $t = MaintenanceTicket::query()->with('room')->where('status', '!=', 'resolved')->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->get();
                $stats = ['Open tickets' => $t->count(), 'Urgent / high' => $t->whereIn('priority', ['urgent', 'high'])->count(), 'Rooms blocked' => $t->where('blocks_room', true)->count(), 'Mine' => $t->where('assigned_to', $user->id)->count(),
                    'Fixed this week' => MaintenanceTicket::query()->where('status', 'resolved')->where('resolved_at', '>=', today()->subDays(7))->count()];
                $lists[] = ['Tickets', self::rows($t->take(12), fn ($x) => ['title' => $x->title.($x->room ? ' - room '.$x->room->number : ''), 'sub' => $x->status, 'url' => route('admin.maintenance.index'), 'badge' => $x->priority]), 'No open tickets.'];
                break;

            case 'accountant':
                $d = ReportService::day(today());
                $stats = ['Revenue today' => Money::inr($d['total_revenue']), 'Received today' => Money::inr($d['received']), 'Expenses this month' => Money::inr((float) Expense::query()->whereBetween('spent_on', [today()->startOfMonth()->toDateString(), $today])->sum('amount')),
                    'Open cash shifts' => CashShift::query()->whereNull('closed_at')->count(), 'Purchase orders open' => PurchaseOrder::query()->where('status', 'ordered')->count(), 'Open PO value' => Money::inr((float) PurchaseOrder::query()->where('status', 'ordered')->sum('total'))];
                $lists[] = ['Latest expenses', self::rows(Expense::query()->latest('spent_on')->latest('id')->limit(8)->get(), fn ($e) => ['title' => (config('hotel.expense_categories')[$e->category] ?? $e->category).' - '.Money::inr($e->amount), 'sub' => $e->paid_to.' '.$e->spent_on->format('d M'), 'url' => route('admin.resource.edit', ['expenses', $e->id]), 'badge' => $e->method]), 'No expenses recorded.'];
                break;

            case 'hr':
                $staff = User::query()->where('hotel_id', Tenant::id())->where('role', '!=', 'owner')->where('active', true)->count();
                $in = AttendanceRecord::query()->whereDate('work_date', today())->whereNotNull('clock_in')->distinct('user_id')->count('user_id');
                $pending = LeaveRequest::query()->with('user')->where('status', 'pending')->orderBy('from_date')->get();
                $stats = ['Active staff' => $staff, 'Clocked in today' => $in, 'Leave to approve' => $pending->count(),
                    'On leave today' => LeaveRequest::query()->where('status', 'approved')->where('from_date', '<=', $today)->where('to_date', '>=', $today)->count()];
                $lists[] = ['Leave waiting for a decision', self::rows($pending->take(10), fn ($l) => ['title' => ($l->user?->name ?? 'Staff').' - '.$l->from_date->format('d M').' to '.$l->to_date->format('d M'), 'sub' => $l->type ?? '', 'url' => route('admin.hr.leave'), 'badge' => 'pending']), 'No leave requests waiting.'];
                break;

            case 'store':
                $low = StockService::lowStock();
                $req = StockRequest::query()->with(['item', 'department'])->where('status', 'requested')->orderBy('id')->get();
                $stats = ['Items in store' => StockItem::query()->where('active', true)->count(), 'Low stock' => $low->count(), 'Requests waiting' => $req->count(), 'Orders on the way' => PurchaseOrder::query()->where('status', 'ordered')->count(),
                    'Stock value' => Money::inr((float) StockItem::query()->get()->sum(fn ($i) => (float) $i->qty * (float) $i->last_cost))];
                $lists[] = ['Department requests', self::rows($req->take(10), fn ($r) => ['title' => rtrim(rtrim((string) $r->quantity, '0'), '.').' '.$r->item?->unit.' '.$r->item?->name, 'sub' => $r->department?->name ?? 'Department', 'url' => route('admin.requests.index'), 'badge' => 'requested']), 'No requests waiting.'];
                $lists[] = ['Running low', self::rows($low->take(10), fn ($i) => ['title' => $i->name, 'sub' => 'min '.rtrim(rtrim((string) $i->min_level, '0'), '.').' '.$i->unit, 'url' => route('admin.stock.show', $i), 'badge' => rtrim(rtrim((string) $i->qty, '0'), '.').' left']), 'Everything is above its minimum.'];
                break;

            case 'front_desk':
            case 'manager':
                $rooms = Room::query()->where('active', true)->count();
                $in = Reservation::query()->where('status', 'checked_in')->count();
                $stats = ['Occupancy tonight' => $rooms ? round($in / $rooms * 100).'%' : '0%', 'In house' => $in,
                    'Arrivals today' => Reservation::query()->whereIn('status', ['pending', 'confirmed'])->where('check_in', $today)->count(), 'Departures today' => Reservation::query()->where('status', 'checked_in')->where('check_out', $today)->count(),
                    'Dirty rooms' => Room::query()->where('status', 'dirty')->count(), 'Awaiting confirmation' => Reservation::query()->where('status', 'pending')->count()];
                if ($profile === 'manager') {
                    $stats += ['Open kitchen orders' => Order::query()->whereIn('status', OrderService::LIVE)->count(), 'Laundry in progress' => LaundryOrder::query()->whereIn('status', ['received', 'washing', 'ready'])->count(),
                        'Open repair tickets' => MaintenanceTicket::query()->where('status', '!=', 'resolved')->count(), 'Low stock items' => StockService::lowStock()->count(), 'Leave to approve' => LeaveRequest::query()->where('status', 'pending')->count()];
                }
                $lists[] = ['Arrivals today', self::rows(Reservation::query()->with(['guest', 'roomType'])->whereIn('status', ['pending', 'confirmed'])->where('check_in', $today)->limit(10)->get(), fn ($r) => ['title' => $r->guest?->name, 'sub' => $r->roomType?->name.' - '.$r->reference, 'url' => route('admin.reservations.show', $r), 'badge' => $r->status]), 'No arrivals.'];
                $lists[] = ['Departures today', self::rows(Reservation::query()->with(['guest', 'room'])->where('status', 'checked_in')->where('check_out', $today)->limit(10)->get(), fn ($r) => ['title' => $r->guest?->name, 'sub' => 'Room '.($r->room?->number ?? '-').' - '.$r->reference, 'url' => route('admin.reservations.show', $r), 'badge' => 'due out']), 'No departures.'];
                break;

            default:
                break;
        }

        $alerts = StaffNotification::query()->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))
            ->where(fn ($q) => $q->whereNull('role')->orWhere('role', $user->role))->latest()->limit(6)->get();

        return ['stats' => $stats, 'lists' => $lists, 'alerts' => $alerts];
    }

    /** One line per department for the owner's and manager's dashboard. */
    public static function glance(): array
    {
        $out = [];
        foreach (\App\Models\Department::query()->where('active', true)->withCount('users')->orderBy('sort')->get() as $d) {
            $headline = match ($d->profile) {
                'housekeeping' => Room::query()->where('status', 'dirty')->count().' rooms to clean',
                'waiter' => Order::query()->whereIn('status', OrderService::LIVE)->count().' open orders',
                'kitchen' => Order::query()->whereIn('status', ['sent', 'ready'])->count().' orders to cook',
                'laundry' => LaundryOrder::query()->whereIn('status', ['received', 'washing', 'ready'])->count().' in the laundry',
                'maintenance' => MaintenanceTicket::query()->where('status', '!=', 'resolved')->count().' open tickets',
                'accountant' => Money::inr(ReportService::day(today())['received']).' received today',
                'hr' => AttendanceRecord::query()->whereDate('work_date', today())->whereNotNull('clock_in')->distinct('user_id')->count('user_id').' clocked in',
                'spa' => \App\Models\SpaBooking::query()->whereDate('starts_at', today())->whereIn('status', ['booked', 'in_progress'])->count().' sessions today',
                'banquet' => \App\Models\BanquetEvent::query()->whereIn('status', ['enquiry', 'tentative', 'confirmed'])->where('event_date', '>=', today()->toDateString())->count().' events ahead',
                'store' => StockService::lowStock()->count().' items low, '.StockRequest::query()->where('status', 'requested')->count().' requests',
                'front_desk' => Reservation::query()->whereIn('status', ['pending', 'confirmed'])->where('check_in', today()->toDateString())->count().' arrivals today',
                default => 'All departments',
            };
            $out[] = ['name' => $d->name, 'profile' => $d->profile, 'users' => $d->users_count, 'headline' => $headline, 'url' => route('admin.portal', $d->profile)];
        }

        return $out;
    }
}
