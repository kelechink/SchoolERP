<?php

namespace App\Http\Controllers;

use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $current): View|RedirectResponse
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
            'staff' => $staff,
            'clock' => $staff ? StaffAttendance::where(['staff_id' => $staff->id, 'date' => $today])->first() : null,
            'work' => array_values(array_filter([
                $school->hasModule('assignments') && $user->canAny(['assignments.create', 'assignments.view']) ? ['Assignments', route('assignments.index'), 'Homework set for your classes'] : null,
                $school->hasModule('staff_attendance') && $user->canAny(['lesson_notes.submit', 'lesson_notes.review']) ? ['Lesson notes', route('lesson-notes.index'), 'Weekly notes and reviews'] : null,
                $school->hasModule('staff_attendance') && ($staff || $user->can('leave.approve')) ? ['Leave', route('leave.index'), 'Apply for leave or decide requests'] : null,
                $school->hasModule('staff_attendance') && $user->can('staff_attendance.manage') ? ['Staff attendance', route('staff-attendance.sheet'), 'Who is in today'] : null,
                $user->can('departments.manage') || $user->can('staff.view') ? ['Departments', route('departments.index'), 'Teams and their heads'] : null,
            ])),
        ]);
    }
}
