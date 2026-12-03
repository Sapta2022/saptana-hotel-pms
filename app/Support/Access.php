<?php

namespace App\Support;

/**
 * Which roles can open which back-office module. The owner can open everything.
 * The sidebar and the route groups both read this list, so they cannot drift apart.
 */
class Access
{
    public const FRONT = ['manager', 'front_desk'];

    /** Every department login except the owner and the general staff profile. */
    public const DEPARTMENTS = ['front_desk', 'housekeeping', 'waiter', 'kitchen', 'laundry', 'maintenance', 'accountant', 'hr', 'store', 'spa', 'banquet'];

    public const MODULES = [
        'dashboard' => ['label' => 'Dashboard', 'roles' => ['manager', 'front_desk', 'housekeeping', 'waiter', 'kitchen', 'laundry', 'maintenance', 'accountant', 'hr', 'store', 'spa', 'banquet', 'staff']],
        'reservations' => ['label' => 'Reservations', 'roles' => ['manager', 'front_desk']],
        'roomchart' => ['label' => 'Room chart', 'roles' => ['manager', 'front_desk', 'housekeeping']],
        'guests' => ['label' => 'Guests', 'roles' => ['manager', 'front_desk']],
        'billing' => ['label' => 'Billing', 'roles' => ['manager', 'front_desk', 'accountant']],
        'audit' => ['label' => 'Night audit', 'roles' => ['manager', 'front_desk', 'accountant']],
        'reports' => ['label' => 'Reports', 'roles' => ['manager', 'accountant']],
        'housekeeping' => ['label' => 'Housekeeping', 'roles' => ['manager', 'front_desk', 'housekeeping']],
        'maintenance' => ['label' => 'Maintenance', 'roles' => ['manager', 'front_desk', 'housekeeping', 'maintenance']],
        'services' => ['label' => 'Room charges (minibar, laundry, spa)', 'roles' => ['manager', 'front_desk', 'housekeeping']],
        'pos' => ['label' => 'Restaurant & kitchen', 'roles' => ['manager', 'front_desk', 'waiter', 'kitchen']],
        'laundry' => ['label' => 'Laundry', 'roles' => ['manager', 'front_desk', 'housekeeping', 'laundry']],
        'inventory' => ['label' => 'Store & stock', 'roles' => ['manager', 'store', 'accountant']],
        'purchase' => ['label' => 'Purchase', 'roles' => ['manager', 'store', 'accountant']],
        'requisitions' => ['label' => 'Stock requests', 'roles' => ['manager', 'store', 'front_desk', 'housekeeping', 'waiter', 'kitchen', 'laundry', 'maintenance', 'accountant', 'hr', 'spa', 'banquet']],
        'banquet' => ['label' => 'Banquets & events', 'roles' => ['manager', 'front_desk', 'banquet', 'accountant']],
        'spa' => ['label' => 'Spa & wellness', 'roles' => ['manager', 'front_desk', 'spa']],
        'payables' => ['label' => 'Supplier payments', 'roles' => ['manager', 'accountant', 'store']],
        'recipes' => ['label' => 'Recipe costing', 'roles' => ['manager', 'kitchen', 'store', 'accountant']],
        'expenses' => ['label' => 'Expenses', 'roles' => ['manager', 'accountant']],
        'rates' => ['label' => 'Rates & offers', 'roles' => ['manager']],
        'distribution' => ['label' => 'OTA & channels', 'roles' => ['manager']],
        'messages' => ['label' => 'Messages', 'roles' => ['manager', 'front_desk']],
        'payroll' => ['label' => 'Payroll', 'roles' => ['manager', 'accountant', 'hr']],
        'hr' => ['label' => 'Staff & HR', 'roles' => ['manager', 'hr']],
        'departments' => ['label' => 'Departments & logins', 'roles' => ['manager', 'hr']],
        'setup' => ['label' => 'Hotel setup', 'roles' => ['manager']],
        'chain' => ['label' => 'Hotels (owner only)', 'roles' => []],
    ];

    public static function allows(?object $user, string $module): bool
    {
        if (! $user || ! $user->active) {
            return false;
        }

        return $user->hasRole(...(self::MODULES[$module]['roles'] ?? []))
            && \App\Services\Subscriptions::moduleEnabled(Tenant::id(), $module);
    }

    /** Role list for route middleware: role:manager,front_desk */
    public static function roles(string $module): string
    {
        return implode(',', self::MODULES[$module]['roles'] ?? []);
    }
}
