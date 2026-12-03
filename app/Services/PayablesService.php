<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Support\Activity;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * What the hotel owes its suppliers: bills (often from a received purchase order), payments against them,
 * a statement per supplier and an ageing of what is overdue. A payment is also written to Expenses so cash out is in one place.
 */
class PayablesService
{
    /** @param array $d supplier_id, bill_no, bill_date, due_date, amount, purchase_order_id, notes */
    public static function addBill(array $d): SupplierBill
    {
        $supplier = Supplier::query()->find($d['supplier_id'] ?? 0) ?? throw new RuntimeException('Choose a supplier.');
        $amount = round((float) ($d['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter the bill amount.');
        }
        $no = trim((string) ($d['bill_no'] ?? ''));
        if ($no === '') {
            throw new RuntimeException('Enter the supplier\'s bill number.');
        }
        if (SupplierBill::query()->where('supplier_id', $supplier->id)->where('bill_no', $no)->where('cancelled', false)->exists()) {
            throw new RuntimeException('Bill '.$no.' is already recorded for '.$supplier->name.'.');
        }
        $po = null;
        if (! empty($d['purchase_order_id'])) {
            $po = PurchaseOrder::query()->find($d['purchase_order_id']);
            if (! $po || $po->supplier_id !== $supplier->id) {
                throw new RuntimeException('That purchase order belongs to a different supplier.');
            }
            if (SupplierBill::query()->where('purchase_order_id', $po->id)->where('cancelled', false)->exists()) {
                throw new RuntimeException($po->number.' already has a bill.');
            }
        }
        $date = Carbon::parse($d['bill_date'] ?? today());
        $due = ! empty($d['due_date']) ? Carbon::parse($d['due_date']) : $date->copy()->addDays($supplier->credit_days ?: (int) config('hotel.default_credit_days', 30));
        $bill = SupplierBill::create(['supplier_id' => $supplier->id, 'purchase_order_id' => $po?->id, 'bill_no' => $no, 'bill_date' => $date, 'due_date' => $due, 'amount' => $amount,
            'notes' => $d['notes'] ?? null, 'created_by' => auth()->id()]);
        Activity::log('payables.bill', $bill, 'Bill '.$no.' from '.$supplier->name.': '.Money::inr($amount));

        return $bill;
    }

    public static function cancelBill(SupplierBill $b): void
    {
        if ($b->paid() > 0) {
            throw new RuntimeException('Payments were made against this bill. Remove or re-allocate them first.');
        }
        $b->update(['cancelled' => true]);
        Activity::log('payables.bill_cancelled', $b, 'Bill '.$b->bill_no.' cancelled');
    }

    /** Oldest bills first. */
    public static function openBills(Supplier $s)
    {
        return SupplierBill::query()->where('supplier_id', $s->id)->where('cancelled', false)->orderBy('due_date')->orderBy('id')->get()->filter(fn ($b) => $b->outstanding() > 0.004)->values();
    }

    /**
     * Pay a supplier. With a bill, the payment goes to that bill. Without one it clears the oldest bills first
     * and anything left stays on account as an advance.
     *
     * @return SupplierPayment[]
     */
    public static function pay(array $d): array
    {
        $s = Supplier::query()->find($d['supplier_id'] ?? 0) ?? throw new RuntimeException('Choose a supplier.');
        $amount = round((float) ($d['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter the amount paid.');
        }
        $method = $d['method'] ?? 'bank';
        $paidOn = Carbon::parse($d['paid_on'] ?? today());

        return DB::transaction(function () use ($s, $amount, $method, $paidOn, $d) {
            $parts = [];
            if (! empty($d['supplier_bill_id'])) {
                $bill = SupplierBill::query()->lockForUpdate()->find($d['supplier_bill_id']);
                if (! $bill || $bill->supplier_id !== $s->id || $bill->cancelled) {
                    throw new RuntimeException('Choose one of this supplier\'s open bills.');
                }
                if ($amount > $bill->outstanding() + 0.004) {
                    throw new RuntimeException('Bill '.$bill->bill_no.' has only '.Money::inr($bill->outstanding()).' left to pay.');
                }
                $parts[] = [$bill->id, $amount];
            } else {
                $left = $amount;
                foreach (self::openBills($s) as $bill) {
                    if ($left <= 0.004) {
                        break;
                    }
                    $take = min($left, $bill->outstanding());
                    $parts[] = [$bill->id, round($take, 2)];
                    $left = round($left - $take, 2);
                }
                if ($left > 0.004) {
                    $parts[] = [null, $left];
                }
            }
            $expense = Expense::create(['spent_on' => $paidOn, 'category' => 'vendor', 'amount' => $amount, 'paid_to' => $s->name, 'method' => $method === 'cheque' ? 'bank' : $method,
                'reference' => $d['reference'] ?? null, 'notes' => 'Supplier payment'.(! empty($d['note']) ? ': '.$d['note'] : ''), 'created_by' => auth()->id()]);
            $out = [];
            foreach ($parts as [$billId, $part]) {
                $out[] = SupplierPayment::create(['supplier_id' => $s->id, 'supplier_bill_id' => $billId, 'amount' => $part, 'method' => $method, 'paid_on' => $paidOn,
                    'reference' => $d['reference'] ?? null, 'note' => $d['note'] ?? null, 'expense_id' => $expense->id, 'created_by' => auth()->id()]);
            }
            Activity::log('payables.paid', $s, 'Paid '.Money::inr($amount).' to '.$s->name.' by '.$method);

            return $out;
        });
    }

    /** Owed to the supplier now: opening balance + bills - payments (a negative number means money paid in advance). */
    public static function balance(Supplier $s): float
    {
        $bills = (float) SupplierBill::query()->where('supplier_id', $s->id)->where('cancelled', false)->sum('amount');
        $paid = (float) SupplierPayment::query()->where('supplier_id', $s->id)->sum('amount');

        return round((float) $s->opening_balance + $bills - $paid, 2);
    }

    /** The money paid on account that is not yet tied to a bill. */
    public static function advance(Supplier $s): float
    {
        return round((float) SupplierPayment::query()->where('supplier_id', $s->id)->whereNull('supplier_bill_id')->sum('amount'), 2);
    }

    /** Statement lines with a running balance. */
    public static function ledger(Supplier $s, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $rows = [];
        foreach (SupplierBill::query()->where('supplier_id', $s->id)->where('cancelled', false)->get() as $b) {
            $rows[] = ['date' => $b->bill_date->toDateString(), 'sort' => 1, 'text' => 'Bill '.$b->bill_no.($b->purchaseOrder ? ' ('.$b->purchaseOrder->number.')' : ''), 'debit' => 0.0, 'credit' => (float) $b->amount];
        }
        foreach (SupplierPayment::query()->where('supplier_id', $s->id)->get() as $p) {
            $rows[] = ['date' => $p->paid_on->toDateString(), 'sort' => 2, 'text' => 'Payment by '.$p->method.($p->reference ? ' ('.$p->reference.')' : '').($p->supplier_bill_id ? '' : ' - on account'), 'debit' => (float) $p->amount, 'credit' => 0.0];
        }
        usort($rows, fn ($a, $b) => [$a['date'], $a['sort']] <=> [$b['date'], $b['sort']]);
        $run = (float) $s->opening_balance;
        $out = [['date' => null, 'text' => 'Opening balance', 'debit' => 0.0, 'credit' => 0.0, 'balance' => round($run, 2)]];
        foreach ($rows as $r) {
            $run += $r['credit'] - $r['debit'];
            $r['balance'] = round($run, 2);
            $out[] = $r;
        }
        if ($from) {
            $out = array_values(array_filter($out, fn ($r) => $r['date'] === null || $r['date'] >= $from->toDateString()));
        }
        if ($to) {
            $out = array_values(array_filter($out, fn ($r) => $r['date'] === null || $r['date'] <= $to->toDateString()));
        }

        return $out;
    }

    /** One row per supplier: what is not yet due, and what is 1-30, 31-60 and over 60 days overdue, plus advances. */
    public static function ageing(): array
    {
        $today = today();
        $rows = [];
        foreach (Supplier::query()->orderBy('name')->get() as $s) {
            $b = ['current' => (float) $s->opening_balance, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0];
            foreach (self::openBills($s) as $bill) {
                $days = $bill->due_date->isBefore($today) ? (int) $bill->due_date->diffInDays($today) : 0;
                $k = $days === 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : 'd90'));
                $b[$k] += $bill->outstanding();
            }
            $adv = self::advance($s);
            $balance = self::balance($s);
            if (abs($balance) > 0.004 || $adv > 0) {
                $rows[] = $b + ['supplier' => $s, 'advance' => $adv, 'balance' => $balance];
            }
        }

        return $rows;
    }
}
