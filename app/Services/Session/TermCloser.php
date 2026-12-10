<?php

namespace App\Services\Session;

use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\ResultPublication;
use App\Models\Score;
use App\Models\Term;
use App\Models\User;
use App\Services\Fees\Balance;
use Illuminate\Support\Facades\DB;

/**
 * Closing a term: check results are published and scores complete, show
 * what is owed (unpaid balances carry forward on next term's invoices),
 * then mark the term closed and move the school to the next term.
 */
class TermCloser
{
    /**
     * @return array{arms: array<int, array>, unpublished: int, missing: int, owing_kobo: int, owing_students: int}
     */
    public function checklist(Term $term): array
    {
        $arms = ClassArm::with(['schoolClass.section.components', 'schoolClass.subjects'])->get()
            ->sortBy(fn ($a) => [$a->schoolClass->level, $a->name]);
        $publications = ResultPublication::where('term_id', $term->id)->pluck('status', 'class_arm_id');
        $enrolled = Enrollment::where(['academic_session_id' => $term->academic_session_id, 'status' => 'active'])
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->get()->groupBy('class_arm_id');
        $scores = Score::where('term_id', $term->id)->whereNotNull('value')
            ->groupBy('class_arm_id')->select('class_arm_id', DB::raw('count(*) as n'))->pluck('n', 'class_arm_id');

        $rows = [];
        foreach ($arms as $arm) {
            $students = $enrolled->get($arm->id, collect())->count();
            if ($students === 0) {
                continue;
            }
            $subjects = $arm->schoolClass->subjects->where('pivot.is_optional', false)->count();
            $expected = $students * $subjects * $arm->schoolClass->section->components->count();
            $rows[] = [
                'arm' => $arm,
                'students' => $students,
                'status' => $publications[$arm->id] ?? 'draft',
                'expected' => $expected,
                'missing' => max(0, $expected - (int) ($scores[$arm->id] ?? 0)),
            ];
        }

        $studentIds = $enrolled->flatten()->pluck('student_id');
        $balances = collect(Balance::forStudents($studentIds))->filter(fn ($b) => $b > 0);

        return [
            'arms' => $rows,
            'unpublished' => collect($rows)->where('status', '!=', 'published')->count(),
            'missing' => collect($rows)->sum('missing'),
            'owing_kobo' => (int) $balances->sum(),
            'owing_students' => $balances->count(),
        ];
    }

    /**
     * Close the term. Unpublished results block closing unless $force, which
     * needs a reason and is logged. Returns the term now current (or null
     * when the next session is not ready yet).
     */
    public function close(Term $term, User $user, bool $force = false, ?string $reason = null): ?Term
    {
        abort_if($term->isClosed(), 422, 'This term is already closed.');
        $check = $this->checklist($term);
        abort_if($check['unpublished'] > 0 && ! $force, 422, 'Publish every class\'s results first, or close anyway with a reason.');
        abort_if($force && blank($reason), 422, 'Give a reason for closing with unpublished results.');

        return DB::transaction(function () use ($term, $user, $check, $force, $reason) {
            $term->update(['closed_at' => now(), 'closed_by' => $user->id]);
            activity()->performedOn($term)->causedBy($user)->event('closed')
                ->withProperties(['unpublished' => $check['unpublished'], 'missing_scores' => $check['missing'], 'owing_kobo' => $check['owing_kobo'], 'forced' => $force, 'reason' => $reason])
                ->log('Closed '.$term->label());

            $next = $term->following();
            // A new session starts only once students have been promoted into it.
            if ($next && ($next->academic_session_id === $term->academic_session_id
                || Enrollment::where('academic_session_id', $next->academic_session_id)->exists())) {
                $next->makeCurrent();

                return $next;
            }

            return null;
        });
    }
}
