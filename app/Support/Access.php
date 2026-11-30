<?php

namespace App\Support;

/**
 * Which roles can open which back-office module. The owner can open everything.
 * The sidebar and the route groups both read this list, so they cannot drift apart.
 */
class Access
{
    public const FRONT = ['manager', 'front_desk'];

    public const MODULES = [
        'dashboard' => ['label' => 'Dashboard', 'roles' => ['manager', 'front_desk', 'housekeeping', 'kitchen', 'maintenance', 'accountant', 'staff']],
        'reservations' => ['label' => 'Reservations', 'roles' => ['manager', 'front_desk']],
        'roomchart' => ['label' => 'Room chart', 'roles' => ['manager', 'front_desk', 'housekeeping']],
        'guests' => ['label' => 'Guests', 'roles' => ['manager', 'front_desk']],
        'billing' => ['label' => 'Billing', 'roles' => ['manager', 'front_desk', 'accountant']],
        'audit' => ['label' => 'Night audit', 'roles' => ['manager', 'front_desk', 'accountant']],
        'reports' => ['label' => 'Reports', 'roles' => ['manager', 'accountant']],
        'housekeeping' => ['label' => 'Housekeeping', 'roles' => ['manager', 'front_desk', 'housekeeping']],
        'maintenance' => ['label' => 'Maintenance', 'roles' => ['manager', 'front_desk', 'housekeeping', 'maintenance']],
        'services' => ['label' => 'Room charges (minibar, laundry, spa)', 'roles' => ['manager', 'front_desk', 'housekeeping']],
        'pos' => ['label' => 'Restaurant & services', 'roles' => ['manager', 'front_desk', 'kitchen']],
        'rates' => ['label' => 'Rates & offers', 'roles' => ['manager']],
        'distribution' => ['label' => 'OTA & channels', 'roles' => ['manager']],
        'messages' => ['label' => 'Messages', 'roles' => ['manager', 'front_desk']],
        'payroll' => ['label' => 'Payroll', 'roles' => ['manager', 'accountant']],
        'hr' => ['label' => 'Staff & HR', 'roles' => ['manager']],
        'setup' => ['label' => 'Hotel setup', 'roles' => ['manager']],
        'chain' => ['label' => 'Chain & SaaS', 'roles' => []],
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
