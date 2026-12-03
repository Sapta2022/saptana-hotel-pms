<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\PayablesService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

class PayablesController extends Controller
{
    public function index()
    {
        $rows = PayablesService::ageing();
        $due = SupplierBill::query()->with('supplier')->where('cancelled', false)->get()->filter(fn ($b) => $b->outstanding() > 0.004)->sortBy('due_date')->take(12);

        return view('admin.payables.index', ['rows' => $rows, 'due' => $due, 'suppliers' => Supplier::query()->where('active', true)->orderBy('name')->get(),
            'totals' => ['balance' => array_sum(array_column($rows, 'balance')), 'overdue' => array_sum(array_map(fn ($r) => $r['d30'] + $r['d60'] + $r['d90'], $rows))]]);
    }

    public function supplier(Supplier $supplier)
    {
        $unbilled = PurchaseOrder::query()->where('supplier_id', $supplier->id)->where('status', 'received')->whereNotIn('id', SupplierBill::query()->where('cancelled', false)->whereNotNull('purchase_order_id')->pluck('purchase_order_id'))->get();

        return view('admin.payables.supplier', ['s' => $supplier, 'ledger' => PayablesService::ledger($supplier), 'open' => PayablesService::openBills($supplier), 'balance' => PayablesService::balance($supplier),
            'advance' => PayablesService::advance($supplier), 'unbilled' => $unbilled, 'bills' => SupplierBill::query()->where('supplier_id', $supplier->id)->latest('bill_date')->limit(30)->get()]);
    }

    public function bill(Request $r, Supplier $supplier)
    {
        $d = $r->validate(['bill_no' => 'required|string|max:40', 'bill_date' => 'required|date', 'due_date' => 'nullable|date', 'amount' => 'required|numeric|min:0.01', 'purchase_order_id' => 'nullable|integer', 'notes' => 'nullable|string|max:300']);
        try {
            PayablesService::addBill($d + ['supplier_id' => $supplier->id]);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Bill recorded.');
    }

    public function pay(Request $r, Supplier $supplier)
    {
        $d = $r->validate(['amount' => 'required|numeric|min:0.01', 'method' => 'required|in:cash,upi,card,bank,cheque', 'paid_on' => 'required|date', 'supplier_bill_id' => 'nullable|integer', 'reference' => 'nullable|string|max:60', 'note' => 'nullable|string|max:200']);
        try {
            PayablesService::pay($d + ['supplier_id' => $supplier->id]);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Payment recorded and added to Expenses.');
    }

    public function cancelBill(SupplierBill $bill)
    {
        try {
            PayablesService::cancelBill($bill);
        } catch (RuntimeException $e) {
            return back()->with('err', $e->getMessage());
        }

        return back()->with('ok', 'Bill cancelled.');
    }

    public function pdf(Supplier $supplier)
    {
        return response(\App\Services\PdfDocuments::statement($supplier), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="statement-'.\Illuminate\Support\Str::slug($supplier->name).'.pdf"']);
    }
}
