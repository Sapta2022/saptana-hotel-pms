<?php

namespace App\Support;

use App\Models\CashShift;

/** Cash shifts arrive in Phase 4; until then payments are simply not tied to a shift. */
class CashDesk
{
    public static function currentShiftId(): ?int
    {
        if (! class_exists(CashShift::class) || ! auth()->check()) {
            return null;
        }

        return CashShift::query()->where('user_id', auth()->id())->whereNull('closed_at')->value('id');
    }
}
