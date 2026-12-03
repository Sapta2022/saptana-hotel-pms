<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BanquetEvent extends Model
{
    use BelongsToHotel, \App\Models\Concerns\PlainDates;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['event_date' => 'date:Y-m-d', 'invoiced_on' => 'date:Y-m-d', 'hall_rent' => 'decimal:2', 'plate_rate' => 'decimal:2', 'hall_gst' => 'decimal:2', 'food_gst' => 'decimal:2',
            'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(BanquetHall::class, 'hall_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BanquetEventLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'banquet_event_id');
    }

    /** Money received for this event, refunds taken off. */
    public function paid(): float
    {
        return round((float) $this->payments()->where('status', 'paid')->whereIn('type', ['payment', 'advance'])->sum('amount') - (float) $this->payments()->where('status', 'paid')->where('type', 'refund')->sum('amount'), 2);
    }

    public function balance(): float
    {
        return round((float) $this->total - $this->paid(), 2);
    }
}
