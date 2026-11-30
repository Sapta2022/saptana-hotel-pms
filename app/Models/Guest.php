<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guest extends Model
{
    use \App\Models\Concerns\PlainDates;
    use BelongsToHotel;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_foreign' => 'boolean',
            'vip' => 'boolean',
            'visa_expiry' => 'date:Y-m-d',
            'date_of_birth' => 'date:Y-m-d',
            'passport_expiry' => 'date:Y-m-d',
            'arrived_india_on' => 'date:Y-m-d',
            'blacklisted' => 'boolean',
        ];
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
