<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservation extends Model
{
    use \App\Models\Concerns\PlainDates;
    use BelongsToHotel;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'check_in' => 'date:Y-m-d',
            'check_out' => 'date:Y-m-d',
            'nightly_rates' => 'array',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'form_c_due_at' => 'datetime',
            'form_c_filed_at' => 'datetime',
            'total_amount' => 'decimal:2',
            'room_total' => 'decimal:2',
            'addons_total' => 'decimal:2',
            'discount' => 'decimal:2',
            'advance_required' => 'decimal:2',
        ];
    }

    public function stayGuests(): HasMany
    {
        return $this->hasMany(StayGuest::class);
    }

    /** Everyone on the booking, primary guest first. */
    public function allGuests()
    {
        $this->loadMissing(['guest', 'stayGuests.guest']);

        return collect([$this->guest])->merge($this->stayGuests->pluck('guest'))->filter()->unique('id')->values();
    }

    public function nights(): int
    {
        return max(1, (int) abs($this->check_in->diffInDays($this->check_out)));
    }

    /** Money received for this booking, net of refunds. */
    public function paid(): float
    {
        $in = (float) $this->payments()->where('status', 'paid')->whereIn('type', ['payment', 'advance', 'credit'])->sum('amount');
        $out = (float) $this->payments()->where('status', 'paid')->where('type', 'refund')->sum('amount');

        return round($in - $out, 2);
    }

    /** Charges posted to the folio after booking (restaurant, minibar, laundry...), tax included, voids excluded. */
    public function extrasTotal(): float
    {
        return round((float) $this->folioItems()->where('voided', false)->sum('total'), 2);
    }

    /** Everything the guest owes: the booked room and add-ons plus folio charges. */
    public function billTotal(): float
    {
        return round((float) $this->total_amount + $this->extrasTotal(), 2);
    }

    public function balance(): float
    {
        return round($this->billTotal() - $this->paid(), 2);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'confirmed', 'checked_in'], true);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function groupBlock(): BelongsTo
    {
        return $this->belongsTo(GroupBlock::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(ReservationAddon::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function folioItems(): HasMany
    {
        return $this->hasMany(FolioItem::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class, 'reservation_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }
}
