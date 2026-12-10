<?php

namespace App\Services\Results;

use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Observation;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Score;
use App\Models\SubjectResult;
use App\Models\Term;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Totals, grades, subject positions, class averages and class positions for
 * one arm in one term. Ties share a position (1, 2, 2, 4). A subject with no
 * scores at all for a student is left out of that student's average.
 */
class ResultCalculator
{
    public function compute(Term $term, ClassArm $arm): void
    {
        $arm->loadMissing('schoolClass.section.gradingScale.bands');
        $scale = $arm->schoolClass->section->gradingScale;

        $studentIds = Enrollment::where(['class_arm_id' => $arm->id, 'academic_session_id' => $term->academic_session_id])
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->pluck('student_id');

        if (CurriculumProfiles::observes($arm->schoolClass->section)) {
            $this->summariseObservations($term, $arm, $studentIds);

            return;
        }

        $scores = Score::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])
            ->whereIn('student_id', $studentIds)
            ->get()
            ->groupBy(fn ($s) => $s->student_id.'|'.$s->subject_id);

        // total per student per subject (only where at least one score exists)
        $totals = $scores->map(fn (Collection $cells) => $cells->whereNotNull('value')->isEmpty()
            ? null
            : round($cells->sum(fn ($c) => (float) $c->value), 2))
            ->filter(fn ($t) => $t !== null);

        DB::transaction(function () use ($term, $arm, $scale, $studentIds, $totals) {
            SubjectResult::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->delete();

            $bySubject = $totals->groupBy(fn ($t, $key) => (int) explode('|', $key)[1], preserveKeys: true);

            foreach ($bySubject as $subjectId => $subjectTotals) {
                $values = $subjectTotals->values();
                $positions = $this->rank($subjectTotals->mapWithKeys(fn ($t, $key) => [(int) explode('|', $key)[0] => $t]));

                foreach ($subjectTotals as $key => $total) {
                    $studentId = (int) explode('|', $key)[0];
                    $grade = $scale?->gradeFor($total);

                    SubjectResult::create([
                        'term_id' => $term->id, 'class_arm_id' => $arm->id, 'subject_id' => $subjectId, 'student_id' => $studentId,
                        'total' => $total, 'grade' => $grade['grade'] ?? null, 'remark' => $grade['remark'] ?? null,
                        'position' => $positions[$studentId],
                        'class_average' => round($values->avg(), 2),
                        'class_highest' => $values->max(),
                        'class_lowest' => $values->min(),
                    ]);
                }
            }

            $perStudent = $totals->groupBy(fn ($t, $key) => (int) explode('|', $key)[0]);
            $averages = $perStudent->map(fn ($t) => round($t->avg(), 2));
            $positions = $this->rank($averages);
            $outOf = $averages->count();

            ResultSummary::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])
                ->whereNotIn('student_id', $averages->keys())
                ->delete();

            foreach ($studentIds as $studentId) {
                if (! $averages->has($studentId)) {
                    continue;
                }

                ResultSummary::updateOrCreate(
                    ['student_id' => $studentId, 'term_id' => $term->id],
                    [
                        'class_arm_id' => $arm->id,
                        'total' => round($perStudent[$studentId]->sum(), 2),
                        'average' => $averages[$studentId],
                        'subjects_count' => $perStudent[$studentId]->count(),
                        'position' => $positions[$studentId],
                        'out_of' => $outOf,
                    ],
                );
            }

            ResultPublication::for($term, $arm)->update(['computed_at' => now()]);
        });
    }

    /**
     * Early-years sections record observations, not scores: a summary marks
     * each observed child as ready for the report card, with no average or
     * position, so approval, publishing and verification work the same way.
     */
    private function summariseObservations(Term $term, ClassArm $arm, Collection $studentIds): void
    {
        $counts = Observation::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->whereIn('student_id', $studentIds)
            ->where(fn ($q) => $q->whereNotNull('descriptor')->orWhereNotNull('note'))
            ->selectRaw('student_id, count(*) as n')->groupBy('student_id')->pluck('n', 'student_id');

        DB::transaction(function () use ($term, $arm, $counts) {
            SubjectResult::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->delete();
            ResultSummary::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->whereNotIn('student_id', $counts->keys())->delete();

            foreach ($counts as $studentId => $n) {
                ResultSummary::updateOrCreate(['student_id' => $studentId, 'term_id' => $term->id],
                    ['class_arm_id' => $arm->id, 'total' => 0, 'average' => 0, 'subjects_count' => $n, 'position' => null, 'out_of' => 0]);
            }

            ResultPublication::for($term, $arm)->update(['computed_at' => now()]);
        });
    }

    /**
     * Competition ranking: highest first, ties share a position.
     *
     * @param  Collection<int, float>  $values  id => value
     * @return array<int, int> id => position
     */
    public function rank(Collection $values): array
    {
        $sorted = $values->sortDesc();
        $positions = [];
        $position = 0;
        $previous = null;

        foreach ($sorted->keys()->values() as $i => $id) {
            if ($previous === null || abs($sorted[$id] - $previous) > 0.0001) {
                $position = $i + 1;
                $previous = $sorted[$id];
            }
            $positions[$id] = $position;
        }

        return $positions;
    }
}
