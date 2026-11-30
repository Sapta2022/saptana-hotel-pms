<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Payment;

/**
 * What a corporate or agent account owes the hotel.
 * "credit" payments are bills charged to the account (they settle the guest's balance and create a receivable);
 * "settlement" payments are money the company later pays (they reduce the receivable only).
 */
class CompanyLedger
{
    public static function charged(Company $c): float
    {
        return (float) Payment::query()->where('company_id', $c->id)->where('type', 'credit')->where('status', 'paid')->sum('amount');
    }

    public static function settled(Company $c): float
    {
        return (float) Payment::query()->where('company_id', $c->id)->where('type', 'settlement')->where('status', 'paid')->sum('amount');
    }

    public static function outstanding(Company $c): float
    {
        return round(self::charged($c) - self::settled($c), 2);
    }

    /** Room left under the credit limit; null when no limit is set. */
    public static function available(Company $c): ?float
    {
        return $c->credit_limit > 0 ? round((float) $c->credit_limit - self::outstanding($c), 2) : null;
    }
}
