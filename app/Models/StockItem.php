<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockItem extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'decimal:2', 'min_level' => 'decimal:2', 'last_cost' => 'decimal:2', 'active' => 'boolean'];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function isLow(): bool
    {
        return (float) $this->min_level > 0 && (float) $this->qty <= (float) $this->min_level;
    }
}
