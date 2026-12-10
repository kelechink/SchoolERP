<?php

namespace App\Services\Teaching;

use App\Models\Department;
use App\Models\Staff;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who reviews a teacher's scheme of work and weekly lesson notes: the head
 * of the teacher's department, and the principal (anyone with
 * lesson_notes.review). Nobody approves their own.
 */
class LessonPlanning
{
    public function canReview(User $user, Staff $author): bool
    {
        if ($author->user_id === $user->id) {
            return false;
        }

        return $user->can('lesson_notes.review') || in_array($author->department_id, $this->headedDepartments($user), true);
    }

    /** Whether this person reviews anyone at all. */
    public function isReviewer(User $user): bool
    {
        return $user->can('lesson_notes.review') || $this->headedDepartments($user) !== [];
    }

    /** Limit a query of plans (with a staff_id column) to what this person may review. */
    public function reviewable(Builder $query, User $user): Builder
    {
        $mine = Staff::where('user_id', $user->id)->value('id');
        $query->where('staff_id', '!=', $mine ?? 0);

        return $user->can('lesson_notes.review') ? $query
            : $query->whereIn('staff_id', Staff::whereIn('department_id', $this->headedDepartments($user))->pluck('id'));
    }

    /** @return list<int> */
    public function headedDepartments(User $user): array
    {
        $staffId = Staff::where('user_id', $user->id)->value('id');

        return $staffId ? Department::where('head_staff_id', $staffId)->pluck('id')->all() : [];
    }

    /** "classId|subjectId" => "JSS 1 · Mathematics" for what this teacher teaches. */
    public function pairs(?Staff $staff): Collection
    {
        if (! $staff) {
            return collect();
        }

        return TeacherAssignment::with(['classArm.schoolClass', 'subject'])->where('staff_id', $staff->id)->get()
            ->sortBy(fn ($t) => [$t->classArm->schoolClass->level, $t->subject->name])
            ->unique(fn ($t) => $t->classArm->school_class_id.'|'.$t->subject_id)
            ->mapWithKeys(fn ($t) => [$t->classArm->school_class_id.'|'.$t->subject_id => $t->classArm->schoolClass->name.' · '.$t->subject->name]);
    }

    /** Teaching weeks in a term (from its dates; 13 if they are not set). */
    public function weeksIn(Term $term): int
    {
        if (! $term->starts_on || ! $term->ends_on) {
            return 13;
        }

        return max(1, min(16, (int) ceil((Carbon::parse($term->starts_on)->diffInDays(Carbon::parse($term->ends_on)) + 1) / 7)));
    }

    /** Which week of the term a date falls in, or null outside the term. */
    public function weekOf(Term $term, Carbon $date): ?int
    {
        if (! $term->starts_on) {
            return null;
        }
        $week = (int) floor(Carbon::parse($term->starts_on)->startOfWeek()->diffInDays($date->copy()->startOfWeek()) / 7) + 1;

        return $week >= 1 && $week <= $this->weeksIn($term) ? $week : null;
    }
}
