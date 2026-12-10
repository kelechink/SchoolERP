<?php

namespace App\Http\Controllers\Results;

use App\Http\Controllers\Controller;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Observation;
use App\Models\ResultPublication;
use App\Models\Score;
use App\Models\Staff;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Services\Results\CurriculumProfiles;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "My classes": a teacher's subject-arm pairs with progress; principals see every arm. */
class ResultsHome extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canAny(['results.enter', 'results.review']), 403);
        $term = Term::current();
        abort_if($term === null, 404, 'No current term. Set one in Setup.');

        $staff = Staff::where('user_id', $user->id)->first();

        $assignments = TeacherAssignment::with(['subject', 'classArm.schoolClass.section.components', 'classArm.schoolClass.section.gradingScale'])
            ->when(! $user->can('results.review'), fn ($q) => $q->where('staff_id', $staff?->id ?? 0))
            ->get()
            ->sortBy(fn ($a) => [$a->classArm->schoolClass->level, $a->classArm->name, $a->subject->name]);

        $counts = Enrollment::where('academic_session_id', $term->academic_session_id)
            ->selectRaw('class_arm_id, count(*) as n')->groupBy('class_arm_id')->pluck('n', 'class_arm_id');

        $entered = Score::where('term_id', $term->id)->whereNotNull('value')
            ->selectRaw('class_arm_id, subject_id, count(*) as n')->groupBy('class_arm_id', 'subject_id')->get()
            ->mapWithKeys(fn ($r) => [$r->class_arm_id.'|'.$r->subject_id => (int) $r->n]);

        $observed = Observation::where('term_id', $term->id)
            ->selectRaw('class_arm_id, subject_id, count(*) as n')->groupBy('class_arm_id', 'subject_id')->get()
            ->mapWithKeys(fn ($r) => [$r->class_arm_id.'|'.$r->subject_id => (int) $r->n]);

        $rows = $assignments->map(function ($a) use ($counts, $entered, $observed) {
            if (CurriculumProfiles::observes($a->classArm->schoolClass->section)) {
                return ['assignment' => $a, 'expected' => $counts[$a->class_arm_id] ?? 0, 'entered' => $observed[$a->class_arm_id.'|'.$a->subject_id] ?? 0, 'observes' => true];
            }
            $expected = ($counts[$a->class_arm_id] ?? 0) * $a->classArm->schoolClass->section->components->count();

            return ['assignment' => $a, 'expected' => $expected, 'entered' => $entered[$a->class_arm_id.'|'.$a->subject_id] ?? 0, 'observes' => false];
        });

        $classTeacherArms = $staff ? ClassArm::with('schoolClass')->where('class_teacher_id', $staff->id)->get() : collect();

        $reviewArms = $user->can('results.review')
            ? ClassArm::with('schoolClass')->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name])
            : collect();

        return view('results.home', [
            'term' => $term,
            'rows' => $rows,
            'classTeacherArms' => $classTeacherArms,
            'reviewArms' => $reviewArms,
            'publications' => ResultPublication::where('term_id', $term->id)->get()->keyBy('class_arm_id'),
        ]);
    }
}
