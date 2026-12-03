<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Expense;
use App\Models\ServiceItem;
use App\Models\StockItem;
use App\Models\Supplier;

/** Simple list-and-form screens for the laundry price list, store items, suppliers and expenses. */
class ErpResources
{
    public static function all(): array
    {
        $depts = fn () => Department::query()->orderBy('sort')->pluck('name', 'id')->all();

        return [
            'laundry-prices' => [
                'label' => 'Laundry price list', 'single' => 'laundry item', 'model' => ServiceItem::class, 'module' => 'laundry', 'order' => 'name',
                'scope' => fn ($q) => $q->where('category', 'laundry'), 'defaults' => fn () => ['category' => 'laundry'],
                'columns' => ['name' => 'Item', 'price' => 'Price', 'gst_rate' => 'GST %', 'active' => 'Active'],
                'search' => ['name'],
                'fields' => [
                    ['name', 'text', 'Item (e.g. Shirt, Saree, Bed sheet)', 'required' => true],
                    ['price', 'number', 'Price per piece (before GST)', 'required' => true],
                    ['gst_rate', 'number', 'GST %', 'default' => 18],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'stock-items' => [
                'label' => 'Stock items', 'single' => 'stock item', 'model' => StockItem::class, 'module' => 'inventory', 'order' => 'name',
                'columns' => ['name' => 'Item', 'category' => 'Category', 'unit' => 'Unit', 'qty' => 'In stock', 'min_level' => 'Minimum', 'active' => 'Active'],
                'search' => ['name', 'sku'],
                'fields' => [
                    ['name', 'text', 'Item name', 'required' => true],
                    ['sku', 'text', 'Code (optional)'],
                    ['category', 'select', 'Category', 'required' => true, 'options' => fn () => config('hotel.stock_categories'), 'default' => 'general'],
                    ['unit', 'text', 'Unit (pcs, kg, litre, box)', 'required' => true, 'default' => 'pcs'],
                    ['min_level', 'number', 'Minimum level (alert when stock reaches this)', 'default' => 0],
                    ['last_cost', 'number', 'Usual cost per unit', 'default' => 0],
                    ['active', 'checkbox', 'In use', 'default' => true],
                ],
            ],
            'suppliers' => [
                'label' => 'Suppliers', 'single' => 'supplier', 'model' => Supplier::class, 'module' => 'purchase', 'order' => 'name',
                'columns' => ['name' => 'Name', 'contact_name' => 'Contact', 'phone' => 'Phone', 'gstin' => 'GSTIN', 'active' => 'Active'],
                'search' => ['name', 'contact_name', 'phone'],
                'fields' => [
                    ['name', 'text', 'Supplier name', 'required' => true],
                    ['contact_name', 'text', 'Contact person'],
                    ['phone', 'text', 'Phone'],
                    ['email', 'email', 'Email'],
                    ['gstin', 'text', 'GSTIN'],
                    ['address', 'text', 'Address'],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'expenses' => [
                'label' => 'Expenses', 'single' => 'expense', 'model' => Expense::class, 'module' => 'expenses', 'order' => '-spent_on',
                'defaults' => fn () => ['created_by' => auth()->id()],
                'columns' => ['spent_on' => 'Date', 'category' => 'Category', 'amount' => 'Amount', 'paid_to' => 'Paid to', 'method' => 'Method', 'department_id' => 'Department'],
                'search' => ['paid_to', 'reference', 'notes'],
                'fields' => [
                    ['spent_on', 'date', 'Date', 'required' => true],
                    ['category', 'select', 'Category', 'required' => true, 'options' => fn () => config('hotel.expense_categories'), 'default' => 'petty_cash'],
                    ['amount', 'number', 'Amount', 'required' => true],
                    ['paid_to', 'text', 'Paid to'],
                    ['method', 'select', 'Paid by', 'options' => fn () => ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank' => 'Bank transfer'], 'default' => 'cash'],
                    ['department_id', 'select', 'Department', 'options' => $depts, 'nullable' => true],
                    ['reference', 'text', 'Bill / reference no.'],
                    ['notes', 'text', 'Notes'],
                ],
            ],
        ];
    }
}
