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

    // School day boundaries, quiet hours and dates are in Nigerian time.
    'timezone' => 'Africa/Lagos',

    /*
    | Figuraid support: the on-call phone gets an SMS for urgent tickets.
    */
    'support' => [
        'oncall_phone' => env('SUPPORT_ONCALL_PHONE'),
        'contact_name' => env('SUPPORT_CONTACT_NAME', 'Figuraid support'),
        // Outside these hours (and at weekends) the AI answers new requests first.
        'hours' => ['start' => '08:00', 'end' => '18:00'],
    ],

    /*
    | Nightly backups: database dump and uploaded files, kept for
    | `keep_days` on the `disk` (point it at off-server storage).
    */
    'billing' => [
        'founding_discount_percent' => (int) env('FOUNDING_DISCOUNT_PERCENT', 20),
        'due_days' => 14,
        'bus_per_term_kobo' => 1_500_000, // bus tracking add-on: ₦15,000 per bus per term
        'reminder_every_days' => 7,
        'read_only_after_days' => 30, // unpaid this long after the due date
    ],

    'backups' => [
        'disk' => env('BACKUP_DISK', 'backups'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    ],

    'messaging' => [
        'whatsapp' => env('WHATSAPP_DRIVER', 'log'), // cloud or log
        'sms' => env('SMS_DRIVER', 'log'),           // termii or log
    ],

    /*
    | Default message wording. Schools can change each one under
    | Communication > Templates. {placeholders} are filled in when sending.
    */
    'message_templates' => [
        'otp' => ['name' => 'Login code', 'body' => '{code} is your {school} parent login code. It expires in 10 minutes. Do not share it.'],
        'absence' => ['name' => 'Absence alert', 'body' => 'Dear parent, {student} was marked {status} at {school} today ({date}). If this is unexpected, please call the school on {phone}.'],
        'fee_reminder' => ['name' => 'Fee reminder', 'body' => 'Dear parent, {student} has an outstanding fee balance of {balance} at {school}.{instalment} Pay securely here: {link}. Reply STOP to stop reminders.'],
        'receipt' => ['name' => 'Payment receipt', 'body' => 'Payment received: {amount} for {student}, receipt {receipt}. Balance: {balance}. Thank you. {school}'],
        'results' => ['name' => 'Results published', 'body' => '{student}\'s {term} results are ready. Log in to see them: {link} {school}'],
        'store_receipt' => ['name' => 'Store order paid', 'body' => 'Order {order} paid: {amount}. Pickup code {code}: show it at the school store to collect {student}\'s items. {school}'],
        'store_collected' => ['name' => 'Store order collected', 'body' => 'Order {order} was {status}. Thank you. {school}'],
        'bus_boarded' => ['name' => 'Boarded the bus', 'body' => '{student} boarded the school bus ({bus}) at {time}. {school}'],
        'bus_approaching' => ['name' => 'Bus approaching', 'body' => 'The school bus ({bus}) is approaching {stop}. {school}'],
        'bus_dropped' => ['name' => 'Dropped off', 'body' => '{student} was dropped off at {stop} at {time}. {school}'],
        'assignment' => ['name' => 'New assignment', 'body' => 'New {subject} assignment for {student}: {title}{due}. {school}'],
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
        'finance_manager' => 'Finance manager',
        'accountant' => 'Accountant',
        'cashier' => 'Cashier',
        'admin_officer' => 'Admin officer',
        'class_teacher' => 'Class teacher',
        'subject_teacher' => 'Subject teacher',
        'storekeeper' => 'Storekeeper',
        'bus_crew' => 'Bus driver / escort',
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
        'promotion_pass_mark' => 40,
        'manual_payment_approval_threshold_kobo' => 5_000_000, // ₦50,000
        'paystack_subaccount' => null,
        'nav_position' => 'left',          // left, right or top: where the main menu sits
        'messaging_channel' => 'whatsapp', // whatsapp first, SMS as fallback; or sms first
        'absence_alerts' => true,
        'fee_reminders' => true,
        'fee_reminder_interval_days' => 7, // at most one reminder per family per this many days     // set by Figuraid when the school's settlement account is verified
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
