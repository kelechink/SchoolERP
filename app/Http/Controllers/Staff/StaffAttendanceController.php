<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\Staff;
use App\Models\StaffAttendance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Staff clock in and out themselves; the admin office keeps the daily sheet. */
class StaffAttendanceController extends Controller
{
    private function now(): Carbon
    {
        return now(config('figureedu.timezone'));
    }

    public function sheet(Request $request): View
    {
        $date = $request->filled('date') ? Carbon::parse($request->string('date')) : $this->now()->startOfDay();
        $staff = Staff::with('department')->where('status', 'active')->orderBy('first_name')->get();

        return view('staff-attendance.sheet', [
            'date' => $date,
            'staff' => $staff,
            'records' => StaffAttendance::whereDate('date', $date->toDateString())->get()->keyBy('staff_id'),
            'onLeave' => LeaveRequest::where('status', 'approved')->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->pluck('staff_id')->flip(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'rows' => ['array'],
            'rows.*.status' => ['required', 'in:present,late,absent,on_leave'],
            'rows.*.clock_in' => ['nullable', 'date_format:H:i'],
            'rows.*.clock_out' => ['nullable', 'date_format:H:i'],
        ]);
        $ids = Staff::pluck('id')->flip();
        foreach ($data['rows'] ?? [] as $staffId => $row) {
            if (isset($ids[$staffId])) {
                StaffAttendance::updateOrCreate(['staff_id' => $staffId, 'date' => $data['date']], $row + ['recorded_by' => $request->user()->id]);
            }
        }

        return back()->with('status', 'Staff attendance saved.');
    }

    /** Self-service from the dashboard. */
    public function clock(Request $request): RedirectResponse
    {
        $staff = Staff::where('user_id', $request->user()->id)->firstOrFail();
        $now = $this->now();
        $record = StaffAttendance::firstOrNew(['staff_id' => $staff->id, 'date' => $now->toDateString()]);

        if (! $record->clock_in) {
            [$h, $m] = array_map('intval', explode(':', $request->user()->school->setting('school_hours')['start']));
            $late = $now->greaterThan($now->copy()->setTime($h, $m)->addMinutes(15));
            $record->fill(['clock_in' => $now->format('H:i'), 'status' => $late ? 'late' : 'present', 'recorded_by' => $request->user()->id])->save();

            return back()->with('status', 'Clocked in at '.$now->format('H:i').($late ? ' (late)' : '').'.');
        }

        $record->update(['clock_out' => $now->format('H:i')]);

        return back()->with('status', 'Clocked out at '.$now->format('H:i').'.');
    }
}
