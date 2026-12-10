<?php

namespace App\Support;

use App\Http\Controllers\Study\ClassQuestionsController;
use App\Models\SafeguardingFlag;
use App\Models\School;
use App\Models\User;
use App\Services\Campus\CampusGroups;
use App\Services\Messaging\ParentChat;
use App\Support\Tenancy\CurrentSchool;

/**
 * The main navigation, shared by the side bar and the top bar so both show
 * the same links. Each link: [label, url, active route pattern(s), icon].
 */
class NavLinks
{
    /** @return array{main: list<array>, more: list<array>} */
    public static function for(?User $user, ?School $school): array
    {
        if (! $user) {
            return ['main' => [], 'more' => []];
        }
        if (app(CurrentSchool::class)->isPlatform()) {
            return ['main' => [
                ['Schools', route('admin.schools.index'), 'admin.schools.*', 'building'],
                ['Support', route('admin.support.index'), 'admin.support.*', 'chat'],
                ['Visits', route('admin.visits.index'), 'admin.visits.*', 'calendar'],
                ['Billing', route('admin.billing.index'), 'admin.billing.*', 'money'],
                ['Tours', route('admin.tours.index'), 'admin.tours.*', 'help'],
                ['Health', route('admin.health.index'), 'admin.health.*', 'chart'],
                ['Usage and costs', route('admin.usage.index'), 'admin.usage.*', 'receipt'],
                ['Contracts', route('admin.contracts.index'), 'admin.contracts.*', 'list'],
            ], 'more' => [
                ['Plans catalogue', route('admin.catalogue.edit'), 'admin.catalogue.*', 'cog'],
                ['Platform audit log', route('admin.audit.index'), 'admin.audit.*', 'key'],
            ]];
        }

        $on = fn (string $module) => $school?->hasModule($module) ?? false;
        $main = array_values(array_filter([
            ['Dashboard', route('dashboard'), 'dashboard', 'home'],
            app(CampusGroups::class)->canViewGroup($user) ? ['All campuses', route('campus.dashboard'), 'campus.*', 'chart'] : null,
            $user->can('students.view') ? ['Students', route('students.index'), 'students.*', 'users'] : null,
            $user->can('enquiries.manage') && $on('enquiries') ? ['Enquiries', route('enquiries.index'), 'enquiries.*', 'phone'] : null,
            $user->can('admissions.manage') && $on('admissions') ? ['Admissions', route('admissions.index'), 'admissions.*', 'inbox'] : null,
            $user->can('guardians.view') ? ['Parents', route('guardians.index'), 'guardians.*', 'family'] : null,
            $user->can('staff.view') ? ['Staff', route('staff.index'), 'staff.*', 'badge'] : null,
            $user->canAny(['attendance.take', 'attendance.manage']) && $on('attendance') ? ['Attendance', route('attendance.index'), 'attendance.*', 'check'] : null,
            $user->canAny(['results.enter', 'results.review']) ? ['Results', route('results.home'), 'results.*', 'book'] : null,
            $user->can('results.review') && $on('ai_insights') ? ['Insights', route('insights.index'), 'insights.*', 'chart'] : null,
            $user->canAny(['results.enter', 'results.override']) && $on('cbt') ? ['CBT', route('cbt.index'), 'cbt.*', 'monitor'] : null,
            $user->canAny(['lesson_notes.submit', 'lesson_notes.review']) && $on('staff_attendance') && \Route::has('schemes.index') ? ['Lesson plans', route('schemes.index'), ['schemes.*', 'lesson-notes.*'], 'pencil'] : null,
            $user->can('fees.view') ? ['Fees', route('fees.invoices'), 'fees.*', 'money'] : null,
            $user->canAny(['accounts.view', 'expenses.record']) && $on('accounts') ? ['Accounts', $user->can('accounts.view') ? route('accounts.statement') : route('accounts.expenses'), 'accounts.*', 'receipt'] : null,
            $user->canAny(['inventory.view', 'store.pickup']) && $on('inventory') ? ['Store', $user->can('inventory.view') ? route('inventory.index') : route('store.pickup'), ['inventory.*', 'store.*'], 'box'] : null,
            $user->can('transport.manage') && $on('bus_tracking') && \Route::has('transport.index') ? ['Transport', route('transport.index'), 'transport.*', 'bus'] : null,
            $user->can('transport.drive') && $on('bus_tracking') && \Route::has('bus.index') ? ['My bus', route('bus.index'), 'bus.*', 'bus'] : null,
            $user->can('payroll.manage') && $on('payroll') ? ['Payroll', route('payroll.index'), ['payroll.*'], 'money'] : null,
            $user->can('messages.view') && $on('communication') ? ['Messages', route('messages.index'), 'messages.*', 'chat'] : null,
            $user->canAny(['messages.view', 'chat.manage', 'results.enter']) && $on('communication') && \Route::has('chat.index')
                ? ['Parent chat', route('chat.index'), 'chat.*', 'chat', $user->canAny(['chat.manage', 'messages.send']) ? app(ParentChat::class)->staffUnreadDirect($user) : 0] : null,
            $on('study_helper') && $user->can('results.class_teacher') && ! $user->can('safeguarding.review') && ClassQuestionsController::armsFor($user)->isNotEmpty()
                ? ['Class questions', route('study.class'), 'study.class', 'sparkle'] : null,
            $user->can('safeguarding.review') && $on('study_helper') ? ['Safeguarding', route('safeguarding.index'), 'safeguarding.*', 'badge', SafeguardingFlag::where('status', 'open')->count()] : null,
            $user->can('assistant.inbox') && $on('ai_assistant') ? ['AI assistant', route('assistant.inbox'), 'assistant.*', 'sparkle'] : null,
        ]));
        $more = array_values(array_filter([
            $user->can('setup.manage') ? ['School setup', route('setup.index'), 'setup.*', 'cog'] : null,
            $user->can('users.view') ? ['Users', route('users.index'), 'users.*', 'key'] : null,
            $user->can('audit.view') ? ['Audit log', route('audit.index'), 'audit.*', 'list'] : null,
            $user->can('school.settings') ? ['Billing', route('billing.index'), 'billing.*', 'receipt'] : null,
            $user->can('data.export') ? ['Download school data', route('data-export.show'), 'data-export.*', 'box'] : null,
        ]));

        return ['main' => $main, 'more' => $more];
    }

    /** Small outline icons (24px paths), so links are easy to find in the side bar. */
    public const ICONS = [
        'home' => 'M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z',
        'users' => 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7m13 9v-1a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
        'family' => 'M7 7a3 3 0 1 0 0-6 3 3 0 0 0 0 6m10 2a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5M2 21v-5a5 5 0 0 1 10 0v5m2 0v-4a3 3 0 0 1 6 0v4',
        'badge' => 'M4 4h16v16H4zM9 10a2 2 0 1 0 4 0 2 2 0 0 0-4 0m-2 7a4 4 0 0 1 8 0',
        'check' => 'M9 12l2 2 4-4M4 4h16v16H4z',
        'inbox' => 'M22 12h-6l-2 3h-4l-2-3H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z',
        'phone' => 'M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z',
        'monitor' => 'M3 4h18v12H3zM8 20h8M12 16v4',
        'pencil' => 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
        'book' => 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5',
        'money' => 'M2 6h20v12H2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M6 9v.01M18 15v.01',
        'box' => 'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
        'bus' => 'M5 17V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v12M5 11h14M5 17h14v2H5zM8 20v1m8-1v1M8 14h.01M16 14h.01',
        'chat' => 'M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-6.4A8 8 0 1 1 21 12',
        'sparkle' => 'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 17l.7 2.3L22 20l-2.3.7L19 23l-.7-2.3L16 20l2.3-.7z',
        'cog' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6m7.4-3a7.4 7.4 0 0 0-.1-1.3l2-1.6-2-3.4-2.4 1a7.5 7.5 0 0 0-2.2-1.3L14.4 3h-4l-.4 2.4a7.5 7.5 0 0 0-2.2 1.3l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 0 0 0 2.6l-2 1.6 2 3.4 2.4-1a7.5 7.5 0 0 0 2.2 1.3l.4 2.4h4l.4-2.4a7.5 7.5 0 0 0 2.2-1.3l2.4 1 2-3.4-2-1.6c.1-.4.1-.9.1-1.3',
        'key' => 'M15 7a4 4 0 1 1-3.9 5H3v3h3v3h3v-3h2.1A4 4 0 0 1 15 7m1 2h.01',
        'list' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'receipt' => 'M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M9 12h6',
        'building' => 'M4 21V5l8-3 8 3v16M9 21v-5h6v5M8 9h.01M12 9h.01M16 9h.01M8 13h.01M12 13h.01M16 13h.01',
        'calendar' => 'M4 5h16v16H4zM4 10h16M8 3v4m8-4v4',
        'help' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20m-2.5-13a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14m0 3h.01',
        'chart' => 'M4 20V10m6 10V4m6 16v-7m4 7H2',
    ];
}
