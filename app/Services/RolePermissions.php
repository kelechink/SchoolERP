<?php

namespace App\Services;

/**
 * Permissions are global names; roles are per school. Each milestone adds
 * the permissions for its modules here.
 */
class RolePermissions
{
    public const MAP = [
        'proprietor' => [
            'school.settings', 'users.view', 'users.manage', 'roles.manage', 'audit.view',
            'dashboard.view',
        ],
        'principal' => ['users.view', 'dashboard.view', 'audit.view'],
        'bursar' => ['dashboard.view'],
        'admin_officer' => ['users.view', 'users.manage'],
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
