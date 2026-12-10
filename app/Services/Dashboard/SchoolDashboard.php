<?php

namespace App\Services\Dashboard;

use App\Http\Controllers\Fees\DebtorsController;
use App\Models\AttendanceRecord;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\InvoiceLine;
use App\Models\LeaveRequest;
use App\Models\LessonNote;
use App\Models\Payment;
use App\Models\ResultPublication;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The proprietor's figures for the current term. Each block is included
 * only for users with the permission to see it.
 */
class SchoolDashboard
{
    private function today(): Carbon
    {
        return now()->setTimezone(config('figureedu.timezone'))->startOfDay();
    }

    public function for(User $user): array
    {
        $term = Term::current();
        if (! $term) {
            return [];
        }
        $out = ['term' => $term->load('academicSession')];

        if ($user->can('fees.view')) {
            $out['fees'] = $this->fees($term);
        }
        if ($user->canAny(['students.view', 'dashboard.view'])) {
            $out['enrolment'] = $this->enrolment($term);
        }
        if ($user->canAny(['attendance.manage', 'dashboard.view'])) {
            $out['attendance'] = $this->attendance($term);
        }
        if ($user->canAny(['staff_attendance.manage', 'leave.approve', 'lesson_notes.review'])) {
            $out['staff'] = $this->staff();
        }
        if ($user->can('results.review')) {
            $out['results'] = $this->results($term);
        }

        return $out;
    }

    public function fees(Term $term): array
    {
        $lines = InvoiceLine::query()->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->where('invoices.term_id', $term->id)->whereIn('invoices.status', ['open', 'paid'])
            ->selectRaw('coalesce(sum(invoice_lines.amount_kobo - invoice_lines.discount_kobo), 0) as expected, coalesce(sum(invoice_lines.paid_kobo), 0) as collected')
            ->first();
        $today = $this->today();
        $paidToday = Payment::where('status', 'successful')->whereBetween('paid_at', [$today->copy()->utc(), $today->copy()->endOfDay()->utc()]);

        return [
            'expected' => (int) $lines->expected,
            'collected' => (int) $lines->collected,
            'rate' => $lines->expected > 0 ? round($lines->collected / $lines->expected * 100, 1) : null,
            'today_count' => (clone $paidToday)->count(),
            'today_kobo' => (int) (clone $paidToday)->sum('amount_kobo'),
            'pending_approval' => Payment::where('status', 'pending_approval')->count(),
            'top_debtors' => DebtorsController::rows()->take(5),
        ];
    }

    public function enrolment(Term $term): array
    {
        $counts = Enrollment::where(['academic_session_id' => $term->academic_session_id, 'status' => 'active'])
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->selectRaw('class_arm_id, count(*) as n')->groupBy('class_arm_id')->pluck('n', 'class_arm_id');
        $byClass = ClassArm::with('schoolClass')->get()->groupBy('school_class_id')
            ->map(fn ($arms) => ['class' => $arms->first()->schoolClass, 'count' => $arms->sum(fn ($a) => (int) ($counts[$a->id] ?? 0))])
            ->filter(fn ($r) => $r['count'] > 0)->sortBy(fn ($r) => $r['class']->level)->values();

        return ['total' => (int) $counts->sum(), 'by_class' => $byClass, 'max' => (int) $byClass->max('count')];
    }

    public function attendance(Term $term): array
    {
        $rate = function ($query) {
            $row = (clone $query)->selectRaw("count(*) as n, sum(case when status in ('present','late') then 1 else 0 end) as here")->first();

            return $row->n ? round($row->here / $row->n * 100, 1) : null;
        };
        $today = $this->today()->toDateString();
        $todayQuery = AttendanceRecord::where('date', $today);

        return [
            'today' => $rate($todayQuery),
            'today_absent' => (clone $todayQuery)->where('status', 'absent')->count(),
            'registers_taken' => (clone $todayQuery)->distinct()->count('class_arm_id'),
            'registers_expected' => Enrollment::where(['academic_session_id' => $term->academic_session_id, 'status' => 'active'])->distinct()->count('class_arm_id'),
            'term' => $rate(AttendanceRecord::where('term_id', $term->id)),
        ];
    }

    public function staff(): array
    {
        $today = $this->today();

        return [
            'active' => Staff::where('status', 'active')->count(),
            'present_today' => StaffAttendance::where('date', $today->toDateString())->whereIn('status', ['present', 'late'])->count(),
            'late_this_week' => StaffAttendance::whereBetween('date', [$today->copy()->startOfWeek()->toDateString(), $today->toDateString()])->where('status', 'late')->count(),
            'on_leave' => LeaveRequest::where('status', 'approved')->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->count(),
            'pending_leave' => LeaveRequest::where('status', 'pending')->count(),
            'notes_waiting' => LessonNote::where('status', 'submitted')->count(),
        ];
    }

    public function results(Term $term): array
    {
        $arms = Enrollment::where(['academic_session_id' => $term->academic_session_id, 'status' => 'active'])->distinct()->count('class_arm_id');

        return [
            'arms' => $arms,
            'published' => ResultPublication::where(['term_id' => $term->id, 'status' => 'published'])->count(),
            'approved' => ResultPublication::where(['term_id' => $term->id, 'status' => 'approved'])->count(),
        ];
    }
}
