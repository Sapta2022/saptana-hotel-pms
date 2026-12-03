<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The standard departments every hotel starts with. Each department hands its users one access profile (a role),
 * so "add a user to Housekeeping" means the user gets the housekeeping screens and nothing else.
 * Owners can add their own departments (for example Spa or Banquets) and pick the profile they should use.
 */
class Departments
{
    /** [name, profile, description] */
    public const DEFAULTS = [
        ['Management', 'manager', 'General manager and managers: everything except the chain and plan screens'],
        ['Front Office', 'front_desk', 'Reservations, check-in and check-out, guest billing, room chart'],
        ['Housekeeping', 'housekeeping', 'Room cleaning, inspections, lost and found'],
        ['Restaurant & Bar', 'waiter', 'Waiters and captains: table orders, room service, restaurant bills'],
        ['Kitchen', 'kitchen', 'Cooks and stewards: kitchen order screen, menu availability'],
        ['Laundry', 'laundry', 'Guest laundry, hotel linen, price list'],
        ['Maintenance', 'maintenance', 'Repair tickets and room blocks'],
        ['Accounts', 'accountant', 'Billing, cash shifts, night audit, reports, expenses, payroll'],
        ['HR & Admin', 'hr', 'Staff records, roster, attendance, leave, payroll, staff logins'],
        ['Store & Purchase', 'store', 'Stock, suppliers, purchase orders, issuing items to departments'],
        ['Spa & Wellness', 'spa', 'Treatments, therapist schedule, spa bills'],
        ['Banquets & Events', 'banquet', 'Halls, event bookings, quotes, advances and event invoices'],
    ];

    /** Short sentence shown on each department's card. */
    public static function profiles(): array
    {
        return collect(config('hotel.roles'))->except('owner')->all();
    }

    /** Raw SQL so it also runs inside the migration, before models are ready. */
    public static function seedRaw(int $hotelId): void
    {
        $now = now();
        foreach (self::DEFAULTS as $i => [$name, $profile, $desc]) {
            if (! DB::table('departments')->where('hotel_id', $hotelId)->where('name', $name)->exists()) {
                DB::table('departments')->insert(['hotel_id' => $hotelId, 'name' => $name, 'profile' => $profile, 'description' => $desc, 'sort' => $i, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $byProfile = DB::table('departments')->where('hotel_id', $hotelId)->pluck('id', 'profile');
        foreach ($byProfile as $profile => $id) {
            DB::table('users')->where('hotel_id', $hotelId)->whereNull('department_id')->where('role', $profile)->update(['department_id' => $id]);
        }
    }

    public static function seed(?int $hotelId = null): void
    {
        self::seedRaw($hotelId ?? Tenant::id());
    }
}
