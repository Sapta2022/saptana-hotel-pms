<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'active' => 'boolean',
            'joined_on' => 'date:Y-m-d',
            'monthly_salary' => 'decimal:2',
            'last_login_at' => 'datetime',
            'is_head' => 'boolean',
        ];
    }

    public function hotel()
    {
        return $this->belongsTo(Hotel::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /** Hotels an owner or chain manager can switch between. */
    public function hotels(): BelongsToMany
    {
        return $this->belongsToMany(Hotel::class, 'hotel_user');
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->isOwner() || in_array($this->role, $roles, true);
    }

    public function roleLabel(): string
    {
        return config('hotel.roles.'.$this->role, ucfirst($this->role));
    }

    /** Hotel ids this user may open. */
    public function accessibleHotelIds(): array
    {
        $ids = $this->hotels()->pluck('hotels.id')->all();
        if ($this->hotel_id) {
            $ids[] = $this->hotel_id;
        }

        return array_values(array_unique($ids));
    }
}
