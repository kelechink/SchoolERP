<?php

namespace App\Services\Results;

use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\ResultPublication;
use App\Models\Score;
use App\Models\ScoreAudit;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only way scores are written. Checks that the teacher teaches the
 * subject in the arm, that the value fits the column, and that published
 * results are changed only by a principal/proprietor with a logged reason.
 */
class ScoreRecorder
{
    public function __construct(private ResultCalculator $calculator) {}

    public function canEnter(User $user, ClassArm $arm, Subject $subject): bool
    {
        if ($user->can('results.override')) {
            return true;
        }

        if (! $user->can('results.enter')) {
            return false;
        }

        $staffId = Staff::where('user_id', $user->id)->value('id');

        return $staffId !== null && TeacherAssignment::where([
            'staff_id' => $staffId, 'class_arm_id' => $arm->id, 'subject_id' => $subject->id,
        ])->exists();
    }

    /**
     * @throws ScoreRejected
     */
    public function record(
        User $user,
        Term $term,
        ClassArm $arm,
        Subject $subject,
        Student $student,
        AssessmentComponent $component,
        float|int|string|null $value,
        ?string $reason = null,
        ?string $clientId = null,
    ): Score {
        if (! $this->canEnter($user, $arm, $subject)) {
            throw new ScoreRejected("You do not teach {$subject->name} in {$arm->label()}.");
        }

        $arm->loadMissing('schoolClass');

        if ($component->section_id !== $arm->schoolClass->section_id) {
            throw new ScoreRejected('That column does not belong to this class.');
        }

        if (! $arm->schoolClass->subjects()->whereKey($subject->id)->exists()) {
            throw new ScoreRejected("{$subject->name} is not offered in {$arm->schoolClass->name}.");
        }

        if (! Enrollment::where(['student_id' => $student->id, 'class_arm_id' => $arm->id, 'academic_session_id' => $term->academic_session_id])->exists()) {
            throw new ScoreRejected("{$student->fullName()} is not in {$arm->label()} this session.");
        }

        $value = $this->normalise($value, $component);

        $published = ResultPublication::isLocked($term->id, $arm->id);

        if ($published) {
            if (! $user->can('results.override')) {
                throw new ScoreRejected('Results for this class are published and locked. Ask the principal to make changes.');
            }
            if (blank($reason)) {
                throw new ScoreRejected('Results are published: give a reason for this change.');
            }
        }

        return DB::transaction(function () use ($user, $term, $arm, $subject, $student, $component, $value, $reason, $clientId, $published) {
            $score = Score::firstOrNew([
                'student_id' => $student->id,
                'subject_id' => $subject->id,
                'term_id' => $term->id,
                'assessment_component_id' => $component->id,
            ]);

            $old = $score->exists ? ($score->value === null ? null : (float) $score->value) : null;

            if ($score->exists && $old === $value) {
                return $score;
            }

            $score->fill(['class_arm_id' => $arm->id, 'value' => $value, 'entered_by' => $user->id])->save();

            // Every change to an existing score is kept; after publication,
            // first entries too.
            if ($old !== null || $published) {
                ScoreAudit::create([
                    'score_id' => $score->id,
                    'old_value' => $old,
                    'new_value' => $value,
                    'reason' => $reason,
                    'after_publication' => $published,
                    'client_id' => $clientId,
                    'user_id' => $user->id,
                    'ip_address' => app()->runningInConsole() ? null : request()->ip(),
                ]);
            }

            if ($published) {
                $this->calculator->compute($term, $arm);
            }

            return $score;
        });
    }

    private function normalise(float|int|string|null $value, AssessmentComponent $component): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            throw new ScoreRejected('Scores must be numbers.');
        }

        $value = round((float) $value, 2);

        if ($value < 0 || $value > $component->max_score) {
            throw new ScoreRejected("{$component->name} is out of {$component->max_score}.");
        }

        return $value;
    }
}
