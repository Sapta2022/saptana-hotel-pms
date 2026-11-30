<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToHotel;

class NightAudit extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'summary' => 'array',
            'locked' => 'boolean',
        ];
    }
}
