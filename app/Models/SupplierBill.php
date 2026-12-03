<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    use BelongsToHotel, \App\Models\Concerns\PlainDates;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['bill_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'amount' => 'decimal:2', 'cancelled' => 'boolean'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function paid(): float
    {
        return round((float) $this->payments()->sum('amount'), 2);
    }

    public function outstanding(): float
    {
        return $this->cancelled ? 0.0 : round((float) $this->amount - $this->paid(), 2);
    }

    public function isOverdue(): bool
    {
        return ! $this->cancelled && $this->outstanding() > 0 && $this->due_date->isBefore(today());
    }
}
