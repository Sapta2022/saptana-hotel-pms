<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToHotel;

class ChannelConnection extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'last_push_at' => 'datetime',
        ];
    }
}
