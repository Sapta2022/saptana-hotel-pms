<?php

namespace App\Models\Concerns;

use App\Models\Hotel;
use App\Models\Scopes\HotelScope;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToHotel
{
    public static function bootBelongsToHotel(): void
    {
        static::addGlobalScope(new HotelScope);

        static::creating(function ($model) {
            if (empty($model->hotel_id) && Tenant::id()) {
                $model->hotel_id = Tenant::id();
            }
        });
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
