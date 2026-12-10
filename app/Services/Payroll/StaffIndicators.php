<?php

namespace App\Services\Payroll;

use App\Models\Assignment;
use App\Models\LeaveRequest;
use App\Models\LessonNote;
use App\Models\Score;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffQuery;
use App\Models\SubjectResult;
use App\Models\Term;
use Illuminate\Support\Carbon;

/** The automatic facts behind a termly appraisal. */
class StaffIndicators
{
    /** @return array<string, mixed> */
    public function for(Staff $staff, Term $term): array
    {
        $start = Carbon::parse($term->starts_on ?? $term->created_at)->startOfDay();
        $end = Carbon::parse(min($term->ends_on ?? now(), now()))->endOfDay();
        $att = StaffAttendance::where('staff_id', $staff->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();
        $recorded = $att->count();
        $present = $att->whereIn('status', ['present', 'late'])->count();

        $pairs = $staff->assignments()->with('classArm')->get();
        $weeks = max(1, (int) ceil($start->diffInDays($end) / 7));
        $notes = LessonNote::where('staff_id', $staff->id)->whereBetween('week_starting', [$start->copy()->startOfWeek()->toDateString(), $end->toDateString()])->get();
        $noteWeeks = $notes->pluck('week_starting')->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->count();
        $onTime = $notes->filter(fn ($n) => $n->created_at->lte(Carbon::parse($n->week_starting)->endOfWeek()))->count();

        $entered = $pairs->filter(fn ($a) => Score::where(['term_id' => $term->id, 'class_arm_id' => $a->class_arm_id, 'subject_id' => $a->subject_id])->exists())->count();

        $avg = fn (Term $t) => $pairs->isEmpty() ? null : SubjectResult::where('term_id', $t->id)
            ->where(fn ($q) => $pairs->each(fn ($a) => $q->orWhere(fn ($w) => $w->where('class_arm_id', $a->class_arm_id)->where('subject_id', $a->subject_id))))->avg('total');
        $previous = Term::where('id', '<', $term->id)->orderByDesc('id')->first();
        $now = $avg($term);
        $before = $previous ? $avg($previous) : null;

        $queries = StaffQuery::where('staff_id', $staff->id)->whereBetween('created_at', [$start, $end])->get();

        return [
            'attendance_percent' => $recorded ? (int) round($present / $recorded * 100) : null,
            'days_recorded' => $recorded,
            'days_late' => $att->where('status', 'late')->count(),
            'days_absent' => $att->where('status', 'absent')->count(),
            'leave_days' => LeaveRequest::where('staff_id', $staff->id)->where('status', 'approved')->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $start)->get()->sum->days(),
            'teaches' => $pairs->count(),
            'lesson_note_weeks' => $noteWeeks,
            'weeks' => $weeks,
            'lesson_notes_on_time' => $notes->count() ? (int) round($onTime / $notes->count() * 100) : null,
            'lesson_notes_approved' => $notes->where('status', 'approved')->count(),
            'scores_entered' => $entered,
            'assignments_set' => $staff->user_id ? Assignment::where('user_id', $staff->user_id)->whereBetween('created_at', [$start, $end])->count() : 0,
            'results_average' => $now !== null ? round($now, 1) : null,
            'results_previous' => $before !== null ? round($before, 1) : null,
            'queries' => $queries->where('kind', 'query')->count(),
            'commendations' => $queries->where('kind', 'commendation')->count(),
        ];
    }

    /** Plain-English lines for the form and the dashboard. @return list<array{0:string,1:string,2:?string}> label, value, tone */
    public static function lines(array $i): array
    {
        $tone = fn (?int $pct, int $good = 90, int $ok = 75) => $pct === null ? null : ($pct >= $good ? 'good' : ($pct >= $ok ? 'ok' : 'bad'));
        $trend = $i['results_average'] === null ? '—' : $i['results_average'].'%'.($i['results_previous'] !== null ? ' (last term '.$i['results_previous'].'%)' : '');

        return array_values(array_filter([
            ['Attendance', $i['attendance_percent'] === null ? 'Not recorded' : $i['attendance_percent'].'% of '.$i['days_recorded'].' days · '.$i['days_late'].' late · '.$i['days_absent'].' absent', $tone($i['attendance_percent'])],
            ['Approved leave', $i['leave_days'].' days', null],
            $i['teaches'] ? ['Lesson notes', $i['lesson_note_weeks'].' of '.$i['weeks'].' weeks'.($i['lesson_notes_on_time'] !== null ? ' · '.$i['lesson_notes_on_time'].'% on time' : ''), $tone((int) round($i['lesson_note_weeks'] / max(1, $i['weeks']) * 100), 85, 60)] : null,
            $i['teaches'] ? ['Scores entered', $i['scores_entered'].' of '.$i['teaches'].' class subjects', $tone((int) round($i['scores_entered'] / $i['teaches'] * 100), 100, 75)] : null,
            $i['teaches'] ? ['Assignments set', (string) $i['assignments_set'], null] : null,
            $i['teaches'] ? ['Class results', $trend, $i['results_previous'] !== null && $i['results_average'] !== null ? ($i['results_average'] >= $i['results_previous'] ? 'good' : 'bad') : null] : null,
            ['Queries and commendations', $i['queries'].' '.str('query')->plural($i['queries']).' · '.$i['commendations'].' '.str('commendation')->plural($i['commendations']), $i['queries'] ? 'bad' : ($i['commendations'] ? 'good' : null)],
        ]));
    }
}
