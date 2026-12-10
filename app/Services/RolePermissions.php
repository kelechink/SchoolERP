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
            'school.settings', 'data.export', 'departments.manage', 'users.view', 'users.manage', 'roles.manage', 'audit.view', 'dashboard.view',
            'setup.manage', 'students.view', 'students.manage', 'students.sensitive', 'guardians.view',
            'guardians.manage', 'staff.view', 'staff.manage', 'staff.bank', 'imports.run',
            'results.review', 'results.publish', 'results.override', 'reports.print',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve', 'attendance.take', 'attendance.manage', 'messages.view', 'messages.send', 'assignments.view', 'staff_attendance.manage', 'leave.approve', 'lesson_notes.review', 'session.manage', 'support.use', 'assistant.inbox', 'assistant.manage', 'inventory.view', 'inventory.manage', 'inventory.approve', 'store.pickup', 'transport.manage', 'payroll.manage', 'payroll.approve', 'appraisals.manage', 'admissions.manage', 'enquiries.manage', 'chat.manage', 'safeguarding.review', 'accounts.view', 'expenses.record', 'expenses.approve',
        ],
        'principal' => [
            'users.view', 'dashboard.view', 'audit.view', 'setup.manage', 'departments.manage', 'students.view', 'students.manage',
            'students.sensitive', 'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage',
            'results.enter', 'results.review', 'results.approve', 'results.publish', 'results.override', 'reports.print',
            'fees.view', 'attendance.take', 'attendance.manage', 'messages.view', 'messages.send', 'assignments.view', 'staff_attendance.manage', 'leave.approve', 'lesson_notes.review', 'leave.apply', 'staff_attendance.self', 'session.manage', 'support.use', 'assistant.inbox', 'assistant.manage', 'inventory.view', 'transport.manage', 'appraisals.manage', 'admissions.manage', 'enquiries.manage', 'chat.manage', 'safeguarding.review',
        ],
        'bursar' => [
            'dashboard.view', 'students.view', 'guardians.view', 'staff.view', 'staff.bank',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve', 'messages.view', 'messages.send', 'leave.apply', 'staff_attendance.self', 'support.use', 'assistant.inbox', 'inventory.view', 'inventory.approve', 'payroll.manage', 'accounts.view', 'expenses.record', 'expenses.approve',
        ],
        // Finance department: the finance manager heads it; accountants keep the
        // ledgers; cashiers take payments at the bursary window.
        'finance_manager' => [
            'dashboard.view', 'students.view', 'guardians.view', 'staff.view', 'staff.bank', 'audit.view',
            'fees.view', 'fees.manage', 'payments.record', 'payments.approve', 'messages.view', 'messages.send', 'leave.apply', 'staff_attendance.self', 'support.use', 'assistant.inbox', 'inventory.view', 'inventory.approve', 'payroll.manage', 'accounts.view', 'expenses.record', 'expenses.approve',
        ],
        'accountant' => ['students.view', 'guardians.view', 'fees.view', 'fees.manage', 'payments.record', 'leave.apply', 'staff_attendance.self', 'accounts.view', 'expenses.record'],
        'cashier' => ['students.view', 'fees.view', 'payments.record', 'leave.apply', 'staff_attendance.self'],
        'admin_officer' => [
            'departments.manage', 'users.view', 'users.manage', 'setup.manage', 'students.view', 'students.manage', 'students.sensitive',
            'guardians.view', 'guardians.manage', 'staff.view', 'staff.manage', 'imports.run',
            'results.review', 'reports.print', 'fees.view', 'payments.record', 'attendance.take', 'attendance.manage', 'messages.view', 'messages.send', 'assignments.view', 'staff_attendance.manage', 'leave.apply', 'staff_attendance.self', 'support.use', 'assistant.inbox', 'assistant.manage', 'transport.manage', 'admissions.manage', 'enquiries.manage', 'chat.manage', 'expenses.record',
        ],
        'class_teacher' => ['results.enter', 'results.class_teacher', 'students.view', 'attendance.take', 'assignments.create', 'lesson_notes.submit', 'leave.apply', 'staff_attendance.self'],
        'subject_teacher' => ['results.enter', 'assignments.create', 'lesson_notes.submit', 'leave.apply', 'staff_attendance.self'],
        'storekeeper' => ['inventory.view', 'inventory.manage', 'store.pickup', 'leave.apply', 'staff_attendance.self'],
        'bus_crew' => ['transport.drive', 'leave.apply', 'staff_attendance.self'],
        'parent' => ['portal.view'],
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
            'data.export' => "Download all the school's data",
            'dashboard.view' => 'See the school dashboard',
            'imports.run' => 'Import students and staff from Excel',
            'session.manage' => 'Close terms and promote students to the next session',
            'support.use' => 'Message Figuraid support and sign off visits',
            'assistant.inbox' => 'Read and reply to parent messages the AI assistant hands over',
            'assistant.manage' => 'Set up the AI assistant and its knowledge base',
        ],
        'People' => [
            'students.view' => 'See students',
            'students.manage' => 'Admit and edit students',
            'admissions.manage' => 'Review online applications, book tests, make offers and admit',
            'chat.manage' => 'Post to every parent in the app, see every class channel and family thread, and remove posts',
            'safeguarding.review' => 'Receive safeguarding alerts and read students\' AI study chats',
            'enquiries.manage' => 'Record enquiries from prospective parents and follow them up until they enrol',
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
            // CBT follows these: teachers run tests for what they teach (results.enter); results.override covers every class.
        ],
        'Attendance and staff' => [
            'attendance.take' => 'Take the register for their own class',
            'attendance.manage' => 'Take or correct any class register',
            'staff_attendance.self' => 'Clock in and out',
            'staff_attendance.manage' => 'Keep the staff attendance sheet',
            'leave.apply' => 'Apply for leave',
            'leave.approve' => 'Approve or decline leave',
            'lesson_notes.submit' => 'Submit lesson notes',
            'lesson_notes.review' => 'Review lesson notes',
            'assignments.create' => 'Set assignments for classes they teach',
            'assignments.view' => 'See all assignments',
        ],
        'Communication' => [
            'messages.view' => 'See messages sent to parents',
            'messages.send' => 'Send broadcasts and edit message wording',
            'portal.view' => 'Use the parent portal',
        ],
        'Finance' => [
            'fees.view' => 'See invoices, payments and debtors',
            'fees.manage' => 'Set fees, discounts and raise invoices',
            'payments.record' => 'Record cash, transfer and POS payments',
            'payments.approve' => "Approve other people's recorded payments",
            'accounts.view' => 'See income and expenditure and the cash book',
            'expenses.record' => 'Record money the school spends',
            'expenses.approve' => "Approve other people's expenses and manage expense categories",
        ],
        'Inventory and store' => [
            'inventory.view' => 'See stock, store orders and the inventory reports',
            'inventory.manage' => 'Keep the catalogue, receive deliveries, record losses, stocktakes and counter sales',
            'store.pickup' => 'Hand over store orders and take payment at the store',
            'inventory.approve' => 'Approve price changes, refunds and issues to staff; reconcile store cash',
        ],
        'Payroll and appraisals' => [
            'payroll.manage' => 'Set salaries, loans and advances; prepare the monthly payroll and export the bank schedule',
            'payroll.approve' => 'Approve the monthly payroll before it is paid',
            'appraisals.manage' => 'Appraise staff and issue queries and commendations',
        ],
        'Transport' => [
            'transport.manage' => 'Keep bus routes, stops and buses, assign students and watch buses live',
            'transport.drive' => 'Run a bus trip: share location and mark students on and off',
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
