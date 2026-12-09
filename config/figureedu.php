<?php

return [
    /*
    | The platform domain. Schools live at {slug}.{domain}; the Figuraid back
    | office lives at {admin_subdomain}.{domain}. Kept in config so the
    | product domain can change without code edits.
    */
    'domain' => env('PLATFORM_DOMAIN', 'figureedu.test'),

    'admin_subdomain' => env('PLATFORM_ADMIN_SUBDOMAIN', 'admin'),

    // Subdomains a school may never take.
    'reserved_slugs' => ['admin', 'www', 'api', 'app', 'mail', 'support', 'status', 'help'],

    'plans' => [
        'essentials' => ['name' => 'Essentials', 'price_per_student_kobo' => 100_000],
        'plus' => ['name' => 'Plus', 'price_per_student_kobo' => 150_000],
        'complete' => ['name' => 'Complete', 'price_per_student_kobo' => 200_000],
    ],

    /*
    | Modules that can be switched on per school, with the lowest plan that
    | includes each one. Add-ons have plan "addon".
    */
    'modules' => [
        'setup' => ['name' => 'School setup', 'plan' => 'essentials'],
        'students' => ['name' => 'Students', 'plan' => 'essentials'],
        'staff' => ['name' => 'Staff', 'plan' => 'essentials'],
        'attendance' => ['name' => 'Attendance', 'plan' => 'essentials'],
        'results' => ['name' => 'Scores and results', 'plan' => 'essentials'],
        'fees' => ['name' => 'Fees', 'plan' => 'essentials'],
        'online_payments' => ['name' => 'Online payments', 'plan' => 'essentials'],
        'reminders' => ['name' => 'Fee reminders', 'plan' => 'essentials'],
        'parent_portal' => ['name' => 'Parent portal', 'plan' => 'essentials'],
        'communication' => ['name' => 'Communication', 'plan' => 'essentials'],
        'dashboard' => ['name' => 'Proprietor dashboard', 'plan' => 'essentials'],
        'ai_assistant' => ['name' => 'WhatsApp AI assistant', 'plan' => 'plus'],
        'weekly_reports' => ['name' => 'Weekly parent reports', 'plan' => 'plus'],
        'assignments' => ['name' => 'Assignments', 'plan' => 'plus'],
        'cbt' => ['name' => 'CBT', 'plan' => 'plus'],
        'admissions' => ['name' => 'Online admissions', 'plan' => 'plus'],
        'staff_attendance' => ['name' => 'Staff attendance, leave and lesson notes', 'plan' => 'plus'],
        'payroll' => ['name' => 'Payroll and appraisals', 'plan' => 'complete'],
        'inventory' => ['name' => 'Inventory and school store', 'plan' => 'complete'],
        'ai_insights' => ['name' => 'AI insights', 'plan' => 'complete'],
        'multi_branch' => ['name' => 'Multi-branch reports', 'plan' => 'complete'],
        'bus_tracking' => ['name' => 'Bus tracking', 'plan' => 'addon'],
        'website' => ['name' => 'School website', 'plan' => 'addon'],
    ],

    'plan_order' => ['essentials', 'plus', 'complete'],

    /*
    | Roles every school starts with. Platform admin is not a school role: it
    | is the users.is_platform_admin flag on a user with no school.
    */
    'school_roles' => [
        'proprietor' => 'Proprietor',
        'principal' => 'Principal / head teacher',
        'bursar' => 'Bursar',
        'admin_officer' => 'Admin officer',
        'class_teacher' => 'Class teacher',
        'subject_teacher' => 'Subject teacher',
        'storekeeper' => 'Storekeeper',
        'parent' => 'Parent / guardian',
        'student' => 'Student',
    ],

    /*
    | Per-school settings and their defaults (stored in schools.settings).
    | These follow the PRD's open questions; each school can change them.
    */
    'school_settings' => [
        'admission_prefix' => null,        // null = derived from the slug
        'staff_prefix' => 'STF',
        'positions_enabled' => true,       // class/subject positions on report cards
        'result_publishers' => ['principal', 'proprietor'],
        'fee_clearance_rule' => 'full',    // full, partial, none
        'school_hours' => ['start' => '07:30', 'end' => '15:00'],
        'quiet_hours' => ['start' => '21:00', 'end' => '07:00'],
        'manual_payment_approval_threshold_kobo' => 5_000_000, // ₦50,000
        'paystack_subaccount' => null,     // set by Figuraid when the school's settlement account is verified
    ],

    /*
    | Affective and psychomotor traits rated 1–5 by the class teacher.
    */
    'traits' => [
        'affective' => ['Punctuality', 'Neatness', 'Politeness', 'Honesty', 'Relationship with others', 'Self-control', 'Attentiveness', 'Perseverance'],
        'psychomotor' => ['Handwriting', 'Verbal fluency', 'Sports and games', 'Handling of tools', 'Drawing and painting', 'Musical skills'],
    ],

    'trait_scale' => [5 => 'Excellent', 4 => 'Very good', 3 => 'Good', 2 => 'Fair', 1 => 'Poor'],
];
