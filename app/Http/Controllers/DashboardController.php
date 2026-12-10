<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Term;
use App\Services\Dashboard\Analytics;
use App\Services\Dashboard\GettingStarted;
use App\Services\Dashboard\SchoolDashboard;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $current, SchoolDashboard $dashboard, GettingStarted $gettingStarted, Analytics $analytics): View|RedirectResponse
    {
        // Parents (who have no staff roles) use the parent portal.
        if ($request->user()->can('portal.view') && $request->user()->getRoleNames()->diff(['parent'])->isEmpty()) {
            return redirect()->route('portal.home');
        }

        $user = $request->user();
        $school = $current->get();
        $staff = Staff::where('user_id', $user->id)->first();
        $today = now()->setTimezone(config('figureedu.timezone'))->toDateString();

        $stats = $school->hasModule('dashboard') ? $dashboard->for($user) : [];

        return view('dashboard', [
            'school' => $school,
            'insights' => $stats ? $this->insights($request, $analytics, $stats['term'], $school) : [],
            'attention' => $analytics->attention($user),
            'roles' => $user->getRoleNames(),
            'stats' => $stats,
            'checklist' => $user->canAny(['setup.manage', 'school.settings']) ? $gettingStarted->steps($school, $user) : [],
            'staff' => $staff,
            'clock' => $staff ? StaffAttendance::where(['staff_id' => $staff->id, 'date' => $today])->first() : null,
            'work' => array_values(array_filter([
                $school->hasModule('assignments') && $user->canAny(['assignments.create', 'assignments.view']) ? ['Assignments', route('assignments.index'), 'Homework set for your classes'] : null,
                $school->hasModule('cbt') && $user->canAny(['results.enter', 'results.override']) ? ['Computer-based tests', route('cbt.index'), 'Question banks, timed tests and results'] : null,
                $school->hasModule('staff_attendance') && $user->canAny(['lesson_notes.submit', 'lesson_notes.review']) ? ['Lesson plans', route('schemes.index'), 'Schemes of work, weekly notes and reviews'] : null,
                $school->hasModule('staff_attendance') && ($staff || $user->can('leave.approve')) ? ['Leave', route('leave.index'), 'Apply for leave or decide requests'] : null,
                $school->hasModule('payroll') && $user->can('payroll.manage') ? ['Payroll', route('payroll.index'), 'Salaries, loans and the monthly payroll'] : null,
                $school->hasModule('payroll') && $staff ? ['My payslips', route('payslips.mine'), 'Payslips and loan balances'] : null,
                $school->hasModule('payroll') && ($staff || $user->can('appraisals.manage')) ? ['Appraisals', route('appraisals.index'), 'Termly appraisals, queries and commendations'] : null,
                $school->hasModule('staff_attendance') && $user->can('staff_attendance.manage') ? ['Staff attendance', route('staff-attendance.sheet'), 'Who is in today'] : null,
                $school->hasModule('inventory') && $user->canAny(['inventory.view', 'store.pickup']) ? ['Store and inventory', $user->can('inventory.view') ? route('inventory.index') : route('store.pickup'), 'Stock, store orders and pickups'] : null,
                $school->hasModule('bus_tracking') && $user->can('transport.drive') ? ['My bus', route('bus.index'), 'Start a trip and mark children on and off'] : null,
                $school->hasModule('bus_tracking') && $user->can('transport.manage') ? ['Transport', route('transport.index'), 'Buses on the road, routes and stops'] : null,
                $user->can('departments.manage') || $user->can('staff.view') ? ['Departments', route('departments.index'), 'Teams and their heads'] : null,
                $user->can('session.manage') ? ['Close the term', route('session.index'), 'Checklist, promotion and the next session'] : null,
                $user->can('support.use') ? ['Figuraid support', route('support.index'), 'Ask for help, see replies and visits'] : null,
                $user->can('school.settings') ? ['FigureEdu billing', route('billing.index'), 'Your plan and invoices'] : null,
            ])),
        ]);
    }

    /** Trends and breakdowns for the chosen period, each only for users allowed to see it. */
    private function insights(Request $request, Analytics $analytics, Term $term, School $school): array
    {
        $user = $request->user();
        $range = $analytics->range($request->query('range'), $term);
        $out = ['range' => $range, 'term_week' => $this->termWeek($term)];
        if ($user->can('fees.view')) {
            $out['collections'] = $analytics->collections($range);
            $out['fees_by_class'] = $analytics->feesByClass($term);
            $out['unpaid_families'] = $analytics->unpaidFamilies($term);
        }
        if ($user->canAny(['attendance.manage', 'dashboard.view'])) {
            $out['attendance'] = $analytics->attendance($range);
        }
        if ($user->can('enquiries.manage') && $school->hasModule('enquiries')) {
            $out['funnel'] = $analytics->funnel($range);
            $out['enquiries'] = $analytics->newEnquiries($range);
        }
        if ($user->can('results.review')) {
            $out['subjects'] = $analytics->subjects($term);
        }

        return $out;
    }

    /** @return array{week: int, weeks: int, pct: int} */
    private function termWeek(Term $term): array
    {
        $start = $term->starts_on->copy()->startOfDay();
        $weeks = max(1, (int) ceil(($start->diffInDays($term->ends_on) + 1) / 7));
        $week = (int) min($weeks, max(1, (int) floor($start->diffInDays(now()) / 7) + 1));

        return ['week' => $week, 'weeks' => $weeks, 'pct' => (int) round($week / $weeks * 100)];
    }
}
