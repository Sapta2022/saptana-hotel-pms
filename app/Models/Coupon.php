<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToHotel;

class Coupon extends Model
{
    use \App\Models\Concerns\PlainDates;
    use BelongsToHotel;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date:Y-m-d',
            'valid_to' => 'date:Y-m-d',
            'active' => 'boolean',
            'value' => 'decimal:2',
        ];
    }
}
