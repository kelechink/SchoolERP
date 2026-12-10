<?php

namespace App\Http\Controllers\Results;

use App\Http\Controllers\Controller;
use App\Models\ClassArm;
use App\Models\ResultComment;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Staff;
use App\Models\Term;
use App\Models\TraitRating;
use App\Services\Insights\CommentDrafter;
use App\Services\Results\CommentSuggester;
use App\Support\SchoolTraits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Class teacher: affective/psychomotor ratings, attendance summary and comment per student. */
class ClassTeacherController extends Controller
{
    private function authorizeArm(Request $request, ClassArm $arm): void
    {
        $user = $request->user();
        $isClassTeacher = $arm->class_teacher_id !== null
            && Staff::where('user_id', $user->id)->value('id') === $arm->class_teacher_id;

        abort_unless($isClassTeacher || $user->can('results.override'), 403);
    }

    public function show(Request $request, ClassArm $arm, CommentSuggester $suggester): View
    {
        $this->authorizeArm($request, $arm);
        $term = Term::current();
        abort_if($term === null, 404);

        $students = $arm->students($term->academicSession)->get();
        $ids = $students->pluck('id');

        return view('results.class-teacher', [
            'term' => $term,
            'arm' => $arm,
            'students' => $students,
            'ratings' => TraitRating::where('term_id', $term->id)->whereIn('student_id', $ids)->get()
                ->mapWithKeys(fn ($r) => [$r->student_id.'|'.$r->trait => $r->rating]),
            'comments' => ResultComment::where('term_id', $term->id)->whereIn('student_id', $ids)->get()->keyBy('student_id'),
            'summaries' => ResultSummary::where('term_id', $term->id)->whereIn('student_id', $ids)->get()->keyBy('student_id'),
            'traits' => SchoolTraits::lists(),
            'traitScale' => SchoolTraits::scale(),
            'suggester' => $suggester,
            'locked' => ResultPublication::isLocked($term->id, $arm->id),
            'canDraft' => $request->user()->school->hasModule('ai_insights'),
        ]);
    }

    /** AI drafts for the class; they show in the comment boxes until the teacher saves. */
    public function draft(Request $request, ClassArm $arm, CommentDrafter $drafter): RedirectResponse
    {
        $this->authorizeArm($request, $arm);
        $term = Term::current();
        abort_if($term === null || ResultPublication::isLocked($term->id, $arm->id), 422, 'Results are published.');

        $result = $drafter->draft($term, $arm, 'class_teacher');

        return back()->with('status', $result['drafted']
            ? "Drafted {$result['drafted']} comments. Read each one, change what you like, then save the class to approve them."
            : 'Compute the broadsheet first: drafts need each student\'s results.');
    }

    public function update(Request $request, ClassArm $arm): RedirectResponse
    {
        $this->authorizeArm($request, $arm);
        $term = Term::current();
        abort_if(ResultPublication::isLocked($term->id, $arm->id) && ! $request->user()->can('results.override'), 403, 'Results are published.');

        $studentIds = $arm->students($term->academicSession)->pluck('students.id')->all();
        $allTraits = collect(SchoolTraits::lists())->flatMap(fn ($list, $domain) => collect($list)->mapWithKeys(fn ($t) => [$t => $domain]));

        $data = $request->validate([
            'students' => ['required', 'array'],
            'students.*.comment' => ['nullable', 'string', 'max:500'],
            'students.*.days_present' => ['nullable', 'integer', 'min:0', 'max:200'],
            'students.*.days_absent' => ['nullable', 'integer', 'min:0', 'max:200'],
            'students.*.traits' => ['nullable', 'array'],
            'students.*.traits.*' => ['nullable', 'integer', 'between:1,5'],
        ]);

        DB::transaction(function () use ($data, $studentIds, $term, $allTraits, $request) {
            foreach ($data['students'] as $studentId => $row) {
                if (! in_array((int) $studentId, $studentIds, true)) {
                    continue; // not in this arm
                }

                ResultComment::updateOrCreate(['student_id' => $studentId, 'term_id' => $term->id], [
                    'class_teacher_comment' => $row['comment'] ?? null,
                    'class_teacher_user_id' => $request->user()->id,
                    'class_teacher_draft' => null, // saving is the teacher's approval of any AI draft
                    'days_present' => $row['days_present'] ?? null,
                    'days_absent' => $row['days_absent'] ?? null,
                ]);

                foreach ($row['traits'] ?? [] as $trait => $rating) {
                    if (! $allTraits->has($trait)) {
                        continue;
                    }
                    if ($rating === null) {
                        TraitRating::where(['student_id' => $studentId, 'term_id' => $term->id, 'trait' => $trait])->delete();

                        continue;
                    }
                    TraitRating::updateOrCreate(
                        ['student_id' => $studentId, 'term_id' => $term->id, 'trait' => $trait],
                        ['domain' => $allTraits[$trait], 'rating' => $rating],
                    );
                }
            }
        });

        return back()->with('status', 'Saved.');
    }
}
