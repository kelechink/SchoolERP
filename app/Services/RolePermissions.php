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
            'school.settings', 'departments.manage', 'users.view', 'users.manage', 'roles.manage', 'audit.view', 'dashboard.view',
            'setup.manage', 'students.view', 'students.manage', 'students.sensitive', 'guardians.view',
            'guardians.manage', 'staff.view', 'staff.manage', 'staff.bank', 'imports.run',
            'results.review', 'results.publish', 'results.override', 'reports.print',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve',
        ],
        'principal' => [
            'users.view', 'dashboard.view', 'audit.view', 'setup.manage', 'departments.manage', 'students.view', 'students.manage',
            'students.sensitive', 'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage',
            'results.enter', 'results.review', 'results.approve', 'results.publish', 'results.override', 'reports.print',
            'fees.view',
        ],
        'bursar' => [
            'dashboard.view', 'students.view', 'guardians.view', 'staff.view', 'staff.bank',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve',
        ],
        // Finance department: the finance manager heads it; accountants keep the
        // ledgers; cashiers take payments at the bursary window.
        'finance_manager' => [
            'dashboard.view', 'students.view', 'guardians.view', 'staff.view', 'staff.bank', 'audit.view',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve',
        ],
        'accountant' => ['students.view', 'guardians.view', 'fees.view', 'fees.manage', 'payments.record'],
        'cashier' => ['students.view', 'fees.view', 'payments.record'],
        'admin_officer' => [
            'departments.manage', 'users.view', 'users.manage', 'setup.manage', 'students.view', 'students.manage', 'students.sensitive',
            'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage', 'imports.run',
            'results.review', 'reports.print', 'fees.view', 'payments.record',
        ],
        'class_teacher' => ['results.enter', 'results.class_teacher', 'students.view'],
        'subject_teacher' => ['results.enter'],
        'storekeeper' => [],
        'parent' => [],
        'student' => [],
    ];

    /** What each permission lets someone do, grouped for the roles page. */
    public const DESCRIPTIONS = [
        'School' => [
            'school.settings' => 'Change school rules and branding',
            'setup.manage' => 'Set up sessions, classes, subjects and grading',
            'departments.manage' => 'Create departments and choose their heads',
            'users.view' => 'See user accounts',
            'users.manage' => 'Manage user accounts',
            'roles.manage' => 'Manage roles',
            'audit.view' => 'Read the audit log',
            'dashboard.view' => 'See the school dashboard',
            'imports.run' => 'Import students and staff from Excel',
        ],
        'People' => [
            'students.view' => 'See students',
            'students.manage' => 'Admit and edit students',
            'students.sensitive' => 'See NIN, NLIN and medical notes',
            'guardians.view' => 'See parents',
            'guardians.manage' => 'Edit parents',
            'staff.view' => 'See staff',
            'staff.manage' => 'Add and edit staff, give logins',
            'staff.bank' => 'See staff bank details',
        ],
        'Results' => [
            'results.enter' => 'Enter scores for subjects they teach',
            'results.class_teacher' => 'Write class teacher comments and ratings',
            'results.review' => 'See broadsheets',
            'results.approve' => 'Approve results',
            'results.publish' => 'Publish results',
            'results.override' => 'Change any score, even after publication (with a reason)',
            'reports.print' => 'Print report cards',
        ],
        'Finance' => [
            'fees.view' => 'See invoices, payments and debtors',
            'fees.manage' => 'Set fees, discounts and raise invoices',
            'payments.record' => 'Record cash, transfer and POS payments',
            'payments.approve' => "Approve other people's recorded payments",
        ],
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
