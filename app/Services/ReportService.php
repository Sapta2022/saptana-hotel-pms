<?php

namespace App\Services;

use App\Models\BlockedDate;
use App\Models\FolioItem;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Numbers for the night audit and the reports. All money is before tax unless the name says tax or total. */
class ReportService
{
    public const REPORTS = [
        'daily' => 'Daily revenue and occupancy',
        'payments' => 'Money received by method',
        'gst' => 'GST summary (from invoices)',
        'sources' => 'Bookings by source',
        'outstanding' => 'Outstanding balances',
        'stays' => 'Stays in the period',
        'nationality' => 'Guests by nationality',
        'extras' => 'Extra charges by category (folio)',
        'orders' => 'Restaurant orders',
    ];

    /** Figures for one business date. */
    public static function day(Carbon $d): array
    {
        $date = $d->toDateString();
        $activeRooms = Room::query()->where('active', true)->count();
        $blockedRooms = BlockedDate::query()->whereNotNull('room_id')->where('start_date', '<=', $date)->where('end_date', '>=', $date)->distinct('room_id')->count('room_id');
        $available = max(0, $activeRooms - $blockedRooms);

        $staying = Reservation::query()->with('addons')->whereIn('status', ['checked_in', 'checked_out'])
            ->where('check_in', '<=', $date)->where('check_out', '>', $date)->get();
        $roomRevenue = 0.0;
        $roomTax = 0.0;
        foreach ($staying as $r) {
            foreach ($r->nightly_rates ?? [] as $n) {
                if ($n['date'] === $date) {
                    $roomRevenue += (float) ($n['net'] ?? $n['rate']);
                    $roomTax += (float) ($n['tax'] ?? 0);
                }
            }
        }

        $arrivedToday = Reservation::query()->with('addons')->whereIn('status', ['checked_in', 'checked_out'])->where('check_in', $date)->get();
        $addonRevenue = (float) $arrivedToday->sum(fn ($r) => $r->addons->sum('total'));
        $addonTax = (float) $arrivedToday->sum(fn ($r) => $r->addons->sum(fn ($a) => $a->total * $a->gst_rate / 100));

        $extras = FolioItem::query()->where('voided', false)->where('posted_on', $date)->get()->groupBy('category')
            ->map(fn ($g) => ['amount' => round($g->sum('amount'), 2), 'tax' => round($g->sum('tax_amount'), 2)]);

        // Restaurant bills paid at the table never reach a room folio, so add them here.
        $tableOrders = \App\Models\Order::query()->where('status', 'billed')->whereNotNull('payment_method')->whereDate('billed_at', $date)->get();
        if ($tableOrders->isNotEmpty()) {
            $rest = $extras->get('restaurant', ['amount' => 0, 'tax' => 0]);
            $extras->put('restaurant', ['amount' => round($rest['amount'] + $tableOrders->sum('subtotal'), 2), 'tax' => round($rest['tax'] + $tableOrders->sum('tax_total'), 2)]);
        }

        $pay = Payment::query()->where('status', 'paid')->whereDate('paid_at', $date)->get();
        $byMethod = [];
        foreach ($pay as $p) {
            if ($p->type === 'credit') {
                continue; // charged to a company account: no money moved yet
            }
            $sign = $p->type === 'refund' ? -1 : 1;
            $byMethod[$p->method] = round(($byMethod[$p->method] ?? 0) + $sign * (float) $p->amount, 2);
        }
        ksort($byMethod);

        $inHouse = Reservation::query()->where('status', 'checked_in')->where('check_in', '<=', $date)->where('check_out', '>', $date)->get();
        $extraAmount = round($extras->sum('amount'), 2);
        $extraTax = round($extras->sum('tax'), 2);
        $occupied = $staying->count();
        $totalRevenue = round($roomRevenue + $addonRevenue + $extraAmount, 2);

        return [
            'date' => $date, 'rooms_available' => $available, 'rooms_occupied' => $occupied,
            'occupancy' => $available ? round($occupied / $available * 100, 1) : 0.0,
            'room_revenue' => round($roomRevenue, 2), 'addon_revenue' => round($addonRevenue, 2), 'extras' => $extras->all(), 'extras_revenue' => $extraAmount,
            'total_revenue' => $totalRevenue, 'tax' => round($roomTax + $addonTax + $extraTax, 2),
            'adr' => $occupied ? round($roomRevenue / $occupied, 2) : 0.0, 'revpar' => $available ? round($roomRevenue / $available, 2) : 0.0,
            'payments' => $byMethod, 'received' => round(array_sum($byMethod), 2),
            'arrivals' => $arrivedToday->count(),
            'departures' => Reservation::query()->where('status', 'checked_out')->whereDate('checked_out_at', $date)->count(),
            'cancellations' => Reservation::query()->where('status', 'cancelled')->whereDate('cancelled_at', $date)->count(),
            'in_house' => $inHouse->count(), 'in_house_balance' => round($inHouse->sum(fn ($r) => max(0, $r->balance())), 2),
        ];
    }

    /** @return array{title:string, columns:array, rows:array, totals:?array} */
    public static function run(string $key, Carbon $from, Carbon $to): array
    {
        return match ($key) {
            'payments' => self::payments($from, $to),
            'gst' => self::gst($from, $to),
            'sources' => self::sources($from, $to),
            'outstanding' => self::outstanding(),
            'stays' => self::stays($from, $to),
            'nationality' => self::nationality($from, $to),
            'extras' => self::extras($from, $to),
            'orders' => self::orders($from, $to),
            default => self::daily($from, $to),
        };
    }

    private static function daily(Carbon $from, Carbon $to): array
    {
        $rows = [];
        $t = ['rooms' => 0, 'avail' => 0, 'room' => 0, 'addon' => 0, 'extra' => 0, 'rev' => 0, 'tax' => 0];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $s = self::day($d);
            $rows[] = [$s['date'], $s['rooms_occupied'].'/'.$s['rooms_available'], $s['occupancy'].'%', $s['room_revenue'], $s['addon_revenue'], $s['extras_revenue'], $s['total_revenue'], $s['tax'], $s['adr'], $s['revpar']];
            $t['rooms'] += $s['rooms_occupied'];
            $t['avail'] += $s['rooms_available'];
            $t['room'] += $s['room_revenue'];
            $t['addon'] += $s['addon_revenue'];
            $t['extra'] += $s['extras_revenue'];
            $t['rev'] += $s['total_revenue'];
            $t['tax'] += $s['tax'];
        }
        $totals = ['Total', $t['rooms'].' room-nights', $t['avail'] ? round($t['rooms'] / $t['avail'] * 100, 1).'%' : '0%', round($t['room'], 2), round($t['addon'], 2), round($t['extra'], 2), round($t['rev'], 2), round($t['tax'], 2),
            $t['rooms'] ? round($t['room'] / $t['rooms'], 2) : 0, $t['avail'] ? round($t['room'] / $t['avail'], 2) : 0];

        return ['title' => self::REPORTS['daily'], 'columns' => ['Date', 'Occupied', 'Occupancy', 'Room revenue', 'Add-ons', 'Extras', 'Total revenue', 'GST', 'ADR', 'RevPAR'], 'rows' => $rows, 'totals' => $totals, 'money' => [3, 4, 5, 6, 7, 8, 9]];
    }

    private static function payments(Carbon $from, Carbon $to): array
    {
        $rows = Payment::query()->where('status', 'paid')->where('type', '!=', 'credit')->whereDate('paid_at', '>=', $from->toDateString())->whereDate('paid_at', '<=', $to->toDateString())->get()
            ->groupBy('method')->map(function ($g, $method) {
                $in = $g->where('type', '!=', 'refund')->sum('amount');
                $out = $g->where('type', 'refund')->sum('amount');

                return [$method, $g->count(), round($in, 2), round($out, 2), round($in - $out, 2)];
            })->values()->all();
        $totals = ['Total', array_sum(array_column($rows, 1)), round(array_sum(array_column($rows, 2)), 2), round(array_sum(array_column($rows, 3)), 2), round(array_sum(array_column($rows, 4)), 2)];

        return ['title' => self::REPORTS['payments'], 'columns' => ['Method', 'Count', 'Received', 'Refunded', 'Net'], 'rows' => $rows, 'totals' => $totals, 'money' => [2, 3, 4]];
    }

    private static function gst(Carbon $from, Carbon $to): array
    {
        $by = [];
        foreach (Invoice::query()->where('status', 'issued')->where('issued_on', '>=', $from->toDateString())->where('issued_on', '<=', $to->toDateString())->get() as $inv) {
            foreach ($inv->tax_breakup ?? [] as $b) {
                $k = (string) $b['rate'];
                $by[$k] ??= ['rate' => $b['rate'], 'taxable' => 0, 'cgst' => 0, 'sgst' => 0];
                $by[$k]['taxable'] += $b['taxable'];
                $by[$k]['cgst'] += $b['cgst'];
                $by[$k]['sgst'] += $b['sgst'];
            }
        }
        ksort($by);
        $rows = array_map(fn ($b) => [rtrim(rtrim(number_format($b['rate'], 2), '0'), '.').'%', round($b['taxable'], 2), round($b['cgst'], 2), round($b['sgst'], 2), round($b['cgst'] + $b['sgst'], 2)], array_values($by));
        $totals = ['Total', round(array_sum(array_column($rows, 1)), 2), round(array_sum(array_column($rows, 2)), 2), round(array_sum(array_column($rows, 3)), 2), round(array_sum(array_column($rows, 4)), 2)];

        return ['title' => self::REPORTS['gst'], 'columns' => ['GST rate', 'Taxable value', 'CGST', 'SGST', 'Total GST'], 'rows' => $rows, 'totals' => $totals, 'money' => [1, 2, 3, 4]];
    }

    private static function sources(Carbon $from, Carbon $to): array
    {
        $rows = Reservation::query()->where('check_in', '>=', $from->toDateString())->where('check_in', '<=', $to->toDateString())->get()->groupBy('source')
            ->map(fn ($g, $s) => [str_replace('_', ' ', $s), $g->count(), $g->whereIn('status', ['cancelled', 'no_show'])->count(), $g->whereNotIn('status', ['cancelled', 'no_show'])->sum('total_amount')])->values()->all();
        $totals = ['Total', array_sum(array_column($rows, 1)), array_sum(array_column($rows, 2)), round(array_sum(array_column($rows, 3)), 2)];

        return ['title' => self::REPORTS['sources'], 'columns' => ['Source', 'Bookings', 'Cancelled / no-show', 'Booked value (excl. cancelled)'], 'rows' => $rows, 'totals' => $totals, 'money' => [3]];
    }

    private static function outstanding(): array
    {
        $rows = Reservation::query()->with('guest')->whereIn('status', ['checked_in', 'checked_out'])->orderByDesc('id')->limit(400)->get()
            ->map(fn ($r) => [$r->reference, $r->guest?->name, $r->status, $r->check_out->toDateString(), $r->billTotal(), $r->paid(), $r->balance()])
            ->filter(fn ($r) => $r[6] > 0.009)->values()->all();
        $totals = ['Total', '', '', '', round(array_sum(array_column($rows, 4)), 2), round(array_sum(array_column($rows, 5)), 2), round(array_sum(array_column($rows, 6)), 2)];

        return ['title' => self::REPORTS['outstanding'], 'columns' => ['Booking', 'Guest', 'Status', 'Check-out', 'Bill', 'Received', 'Balance'], 'rows' => $rows, 'totals' => $totals, 'money' => [4, 5, 6]];
    }

    private static function stays(Carbon $from, Carbon $to): array
    {
        $rows = Reservation::query()->with(['guest', 'roomType', 'room'])->whereNotIn('status', ['cancelled', 'no_show'])->where('check_in', '<=', $to->toDateString())->where('check_out', '>', $from->toDateString())
            ->orderBy('check_in')->get()->map(fn ($r) => [$r->reference, $r->guest?->name, $r->roomType?->name, $r->room?->number, $r->check_in->toDateString(), $r->check_out->toDateString(), $r->nights(), $r->status, $r->total_amount])->all();

        return ['title' => self::REPORTS['stays'], 'columns' => ['Booking', 'Guest', 'Room type', 'Room', 'Arrive', 'Depart', 'Nights', 'Status', 'Total'], 'rows' => $rows, 'totals' => null, 'money' => [8]];
    }

    private static function nationality(Carbon $from, Carbon $to): array
    {
        $rows = Reservation::query()->with('guest')->whereIn('status', ['checked_in', 'checked_out'])->where('check_in', '<=', $to->toDateString())->where('check_out', '>', $from->toDateString())->get()
            ->groupBy(fn ($r) => $r->guest?->nationality ?: 'Unknown')->map(fn ($g, $n) => [$n, $g->count(), $g->sum(fn ($r) => $r->nights())])->sortByDesc(1)->values()->all();

        return ['title' => self::REPORTS['nationality'], 'columns' => ['Nationality', 'Bookings', 'Room-nights'], 'rows' => $rows, 'totals' => null, 'money' => []];
    }

    private static function extras(Carbon $from, Carbon $to): array
    {
        $items = FolioItem::query()->where('voided', false)->whereBetween('posted_on', [$from->toDateString(), $to->toDateString()])->get()->groupBy('category');
        $rows = [];
        foreach ($items as $cat => $g) {
            $rows[] = [config('hotel.folio_categories.'.$cat, ucfirst($cat)), $g->count(), round($g->sum('amount'), 2), round($g->sum('tax_amount'), 2), round($g->sum('total'), 2)];
        }
        $totals = ['Total', array_sum(array_column($rows, 1)), round(array_sum(array_column($rows, 2)), 2), round(array_sum(array_column($rows, 3)), 2), round(array_sum(array_column($rows, 4)), 2)];

        return ['title' => self::REPORTS['extras'], 'columns' => ['Category', 'Charges', 'Amount', 'GST', 'Total'], 'rows' => $rows, 'totals' => $totals, 'money' => [2, 3, 4]];
    }

    private static function orders(Carbon $from, Carbon $to): array
    {
        $orders = \App\Models\Order::query()->with('room')->whereBetween(\Illuminate\Support\Facades\DB::raw('date(created_at)'), [$from->toDateString(), $to->toDateString()])->orderBy('id')->get();
        $rows = $orders->map(fn ($o) => [$o->number, $o->created_at->format('d M Y H:i'), \App\Services\OrderService::TYPES[$o->type] ?? $o->type, $o->room ? 'Room '.$o->room->number : (string) $o->table_label,
            $o->status === 'billed' ? ($o->payment_method ?: 'room') : $o->status, (float) $o->subtotal, (float) $o->tax_total, (float) $o->total])->all();
        $billed = $orders->where('status', 'billed');
        $totals = ['Billed', $billed->count().' orders', '', '', '', round($billed->sum('subtotal'), 2), round($billed->sum('tax_total'), 2), round($billed->sum('total'), 2)];

        return ['title' => self::REPORTS['orders'], 'columns' => ['Bill', 'Time', 'Type', 'Table / room', 'Status / paid by', 'Subtotal', 'GST', 'Total'], 'rows' => $rows, 'totals' => $totals, 'money' => [5, 6, 7]];
    }
}
