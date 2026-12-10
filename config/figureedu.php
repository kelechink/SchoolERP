<?php

use App\Services\Security\TwoFactor;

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
        'accounts' => ['name' => 'Expenses and accounts', 'plan' => 'essentials'],
        'reminders' => ['name' => 'Fee reminders', 'plan' => 'essentials'],
        'parent_portal' => ['name' => 'Parent portal', 'plan' => 'essentials'],
        'communication' => ['name' => 'Communication', 'plan' => 'essentials'],
        'enquiries' => ['name' => 'Enquiries and follow-up', 'plan' => 'essentials'],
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
        'study_helper' => ['name' => 'AI study helper for students', 'plan' => 'complete'],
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
        // Multi-campus groups: each campus gets its own invoice, priced on the
        // group's combined student count. Percent off the plan, by size.
        'group_discount_tiers' => [1000 => 15, 500 => 10, 250 => 5],
    ],

    /*
    | Messaging and AI allowances per active student per month, by plan, and
    | what each unit costs Figuraid. The back office compares real usage
    | with these to check pricing. Editable in the plans catalogue.
    */
    'usage' => [
        'allowances' => [
            'essentials' => ['sms' => 2, 'whatsapp' => 6, 'ai' => 0],
            'plus' => ['sms' => 3, 'whatsapp' => 10, 'ai' => 4],
            'complete' => ['sms' => 4, 'whatsapp' => 15, 'ai' => 8],
        ],
        'unit_costs_kobo' => [
            'sms' => 450,        // per SMS page
            'whatsapp' => 900,   // per template message (utility, Nigeria)
            'ai_per_1k_tokens' => 1_200,
        ],
        'months_per_term' => 4,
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
        'payslip_ready' => ['name' => 'Payslip ready', 'body' => 'Hello {name}, your payslip for {month} is ready. Net pay: {net}. View it here: {link} {school}'],
        'appraisal_shared' => ['name' => 'Appraisal shared with staff', 'body' => 'Hello {name}, your appraisal for {term} is ready to read and acknowledge: {link} {school}'],
        'chat_nudge' => ['name' => 'Unread message reminder', 'body' => 'You have a new message from {school}: "{excerpt}" Read and reply in the parent app: {link}'],
        'enquiry_thanks' => ['name' => 'Enquiry: thank you', 'body' => 'Dear {name}, thank you for your interest in {school}. We would love to show you round. Visit any weekday 8am–3pm, or call {phone} to book a time.{apply} Reply STOP to stop these messages.'],
        'enquiry_visit' => ['name' => 'Enquiry: invite to visit', 'body' => 'Dear {name}, a gentle reminder from {school}: you are welcome to visit and meet our teachers{child}. Call {phone} to book a visit. Reply STOP to stop these messages.'],
        'enquiry_apply' => ['name' => 'Enquiry: apply', 'body' => 'Dear {name}, admission into {class} at {school} is open.{apply} Call {phone} if you have any questions. Reply STOP to stop these messages.'],
        'enquiry_nudge' => ['name' => 'Enquiry: spaces filling', 'body' => 'Dear {name}, spaces for {class} at {school} are filling up for the new term. We would be glad to welcome{child} to our school.{apply} Reply STOP to stop these messages.'],
        'enquiry_checkin' => ['name' => 'Enquiry: monthly check-in', 'body' => 'Dear {name}, {school} here. We are still keeping a place in mind{child}. Call {phone} or reply to this message whenever you are ready.{apply} Reply STOP to stop these messages.'],
        'practice_ready' => ['name' => 'Practice quiz ready for review', 'body' => 'Hello {name}, the AI has drafted {count} practice questions for {class} on "{topic}". Review and publish them here: {link} {school}'],
        'practice_report' => ['name' => 'Weekly practice report', 'body' => "{student}'s practice this week at {school}:\n{lines}\n{summary} Practise at {link} with practice PIN {pin}."],
        'staff_query' => ['name' => 'Staff query or commendation', 'body' => 'Hello {name}, you have a new {kind} from the school: "{subject}". Read it here: {link} {school}'],
        'admission_received' => ['name' => 'Application received', 'body' => 'Dear {parent}, we have received {child}\'s application ({number}).{fee} Follow its progress here: {link} {school}'],
        'admission_test' => ['name' => 'Entrance test or interview booked', 'body' => 'Dear {parent}, {child}\'s entrance assessment is on {when} at {venue}. Details: {link} {school}'],
        'admission_offer' => ['name' => 'Offer of admission', 'body' => 'Congratulations! {child} has been offered a place in {class}. Read and accept the offer here: {link} {school}'],
        'admission_regret' => ['name' => 'Application not successful', 'body' => 'Dear {parent}, thank you for applying. We are sorry we cannot offer {child} a place this time. {school}'],
        'admission_welcome' => ['name' => 'Admission confirmed', 'body' => 'Welcome! {child} is now a student in {class}, admission number {admission_no}. Sign in with this phone number to see fees and results: {link} {school}'],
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
    /*
    | Account security. Platform staff always need two-step sign-in in
    | production; schools choose which roles must use it (finance roles by
    | default). Both can be relaxed by env for local demos and tests.
    */
    'security' => [
        'platform_two_factor' => (bool) env('PLATFORM_REQUIRE_2FA', true),
        'support_minutes' => 30, // how long a support visit to a school lasts
    ],

    'school_settings' => [
        'two_factor_roles' => env('TWO_FACTOR_REQUIRED_DEFAULT', true) ? TwoFactor::RECOMMENDED_ROLES : [],
        'support_access' => true,          // Figuraid support may open a read-only visit (always logged and notified)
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
        'admissions' => [
            'form_fee_kobo' => 0,          // e.g. 500_000 for ₦5,000; 0 = free
            'open' => true,                // the public form takes applications
            'intro' => null,               // short note shown at the top of the form
        ],
        'chat' => [
            'nudge_after_minutes' => 60, // WhatsApp/SMS reminder for an unread direct message; 0 = never
        ],
        'enquiries' => [
            'auto_follow_up' => true,     // send the follow-up messages below until the family enrols or says stop
            // Days after the enquiry, and the message to send. After the last, a check-in every `then_every_days`.
            'sequence' => [[0, 'enquiry_thanks'], [3, 'enquiry_visit'], [7, 'enquiry_apply'], [14, 'enquiry_nudge']],
            'then_every_days' => 30,
            'max_messages' => 8,          // stop after this many automatic messages
        ],
        'practice' => [
            'enabled' => true,          // weekly practice quizzes from approved lesson notes
            'questions' => 10,          // new questions per quiz (revision questions are added on top)
            'research' => true,         // the AI may search the web to check facts
            'auto_publish' => false,    // false: the teacher reviews before students see it
            'duration_minutes' => 20,
        ],
        'payroll' => [
            'late_deduction_kobo' => 50_000, // ₦500 for each day late; 0 to switch off
            'deduct_absence' => true,         // a day's pay for each unexplained absence
            'pension_percent' => 8,           // employee pension contribution
        ],
        'fee_reminder_interval_days' => 7, // at most one reminder per family per this many days     // set by Figuraid when the school's settlement account is verified
    ],

    /*
    | Affective and psychomotor traits rated 1–5 by the class teacher.
    */
    'traits' => [
        'affective' => ['Punctuality', 'Neatness', 'Politeness', 'Honesty', 'Relationship with others', 'Self-control', 'Attentiveness', 'Perseverance'],
        'psychomotor' => ['Handwriting', 'Verbal fluency', 'Sports and games', 'Handling of tools', 'Drawing and painting', 'Musical skills'],
    ],

    /*
    | PAYE: annual taxable income bands (kobo, upper limit) and rates (%),
    | following the Nigeria Tax Act 2025 bands in force from January 2026.
    | Pension is deducted before tax. Check with the school's tax adviser and
    | change the bands here if the law changes.
    */
    'paye_bands' => [
        [80_000_000, 0],       // first ₦800,000
        [300_000_000, 15],     // next ₦2.2m
        [1_200_000_000, 18],   // next ₦9m
        [2_500_000_000, 21],   // next ₦13m
        [5_000_000_000, 23],   // next ₦25m
        [null, 25],            // above ₦50m
    ],

    'trait_scale' => [5 => 'Excellent', 4 => 'Very good', 3 => 'Good', 2 => 'Fair', 1 => 'Poor'],
];
