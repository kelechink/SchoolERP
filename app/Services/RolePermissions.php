<?php

namespace App\Services;

/**
 * Permissions are global names; roles are per school. Each milestone adds
 * the permissions for its modules here; `php artisan figureedu:sync-roles`
 * applies changes to existing schools.
 */
class RolePermissions
{
    public const MAP = [
        'proprietor' => [
            'school.settings', 'users.view', 'users.manage', 'roles.manage', 'audit.view', 'dashboard.view',
            'setup.manage', 'students.view', 'students.manage', 'students.sensitive', 'guardians.view',
            'guardians.manage', 'staff.view', 'staff.manage', 'staff.bank', 'imports.run',
            'results.review', 'results.publish', 'results.override', 'reports.print',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve',
        ],
        'principal' => [
            'users.view', 'dashboard.view', 'audit.view', 'setup.manage', 'students.view', 'students.manage',
            'students.sensitive', 'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage',
            'results.enter', 'results.review', 'results.approve', 'results.publish', 'results.override', 'reports.print',
            'fees.view',
        ],
        'bursar' => [
            'dashboard.view', 'students.view', 'guardians.view', 'staff.view', 'staff.bank',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve',
        ],
        'admin_officer' => [
            'users.view', 'users.manage', 'setup.manage', 'students.view', 'students.manage', 'students.sensitive',
            'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage', 'imports.run',
            'results.review', 'reports.print', 'fees.view', 'payments.record',
        ],
        'class_teacher' => ['results.enter', 'results.class_teacher', 'students.view'],
        'subject_teacher' => ['results.enter'],
        'storekeeper' => [],
        'parent' => [],
        'student' => [],
    ];

    /** @return list<string> */
    public static function for(string $role): array
    {
        return self::MAP[$role] ?? [];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::MAP))));
    }
}
