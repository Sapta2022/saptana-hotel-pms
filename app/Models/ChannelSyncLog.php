<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToHotel;

class ChannelSyncLog extends Model
{
    use BelongsToHotel;

    protected $guarded = [];
}
