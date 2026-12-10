<?php

namespace App\Http\Controllers;

use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Services\Dashboard\GettingStarted;
use App\Services\Dashboard\SchoolDashboard;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $current, SchoolDashboard $dashboard, GettingStarted $gettingStarted): View|RedirectResponse
    {
        // Parents (who have no staff roles) use the parent portal.
        if ($request->user()->can('portal.view') && $request->user()->getRoleNames()->diff(['parent'])->isEmpty()) {
            return redirect()->route('portal.home');
        }

        $user = $request->user();
        $school = $current->get();
        $staff = Staff::where('user_id', $user->id)->first();
        $today = now()->setTimezone(config('figureedu.timezone'))->toDateString();

        return view('dashboard', [
            'school' => $school,
            'roles' => $user->getRoleNames(),
            'stats' => $school->hasModule('dashboard') ? $dashboard->for($user) : [],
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
}
