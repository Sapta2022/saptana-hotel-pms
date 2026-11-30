<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToHotel;

class ChannelConnection extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    /** Decrypted settings: endpoint and api_key. */
    public function creds(): array
    {
        try {
            return $this->credentials ? (json_decode(\Illuminate\Support\Facades\Crypt::decryptString($this->credentials), true) ?: []) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    public function setCreds(array $c): void
    {
        $this->credentials = \Illuminate\Support\Facades\Crypt::encryptString(json_encode($c));
    }

    protected function casts(): array
    {
        return [
            'last_push_at' => 'datetime',
            'auto_push' => 'boolean',
        ];
    }
}
