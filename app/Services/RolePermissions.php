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
        ],
        'principal' => [
            'users.view', 'dashboard.view', 'audit.view', 'setup.manage', 'students.view', 'students.manage',
            'students.sensitive', 'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage',
        ],
        'bursar' => ['dashboard.view', 'students.view', 'guardians.view', 'staff.view', 'staff.bank'],
        'admin_officer' => [
            'users.view', 'users.manage', 'setup.manage', 'students.view', 'students.manage', 'students.sensitive',
            'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage', 'imports.run',
        ],
        'class_teacher' => [],
        'subject_teacher' => [],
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
