<?php

namespace App\Http\Controllers\Cbt;

use App\Http\Controllers\Controller;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\LessonNote;
use App\Models\Term;
use App\Services\Cbt\CbtEngine;
use App\Services\Cbt\WeeklyPractice;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Teachers' side of weekly practice: draft from a lesson note, review, publish, PIN cards, settings. */
class PracticeController extends Controller
{
    public function __construct(private WeeklyPractice $practice, private CbtEngine $engine) {}

    private function authorise(Request $request, int $classId, int $subjectId): void
    {
        abort_unless($this->engine->pairs($request->user())->has($classId.'|'.$subjectId), 403);
    }

    /** "Make a practice quiz now" from an approved lesson note. */
    public function fromNote(Request $request, LessonNote $note): RedirectResponse
    {
        $this->authorise($request, $note->school_class_id, $note->subject_id);
        try {
            $test = $this->practice->forNote($note, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('cbt.show', $test)->with('status', $test->status === 'draft'
            ? 'The AI drafted '.count($test->question_ids).' questions. Check them, remove any you don\'t want, then publish.'
            : 'Practice quiz published.');
    }

    public function act(Request $request, CbtTest $test): RedirectResponse
    {
        abort_unless($test->isPractice(), 404);
        $this->authorise($request, $test->school_class_id, $test->subject_id);
        $data = $request->validate([
            'action' => ['required', Rule::in(['publish', 'remove', 'redraft'])],
            'question' => ['nullable', 'integer'],
        ]);

        try {
            switch ($data['action']) {
                case 'publish':
                    $n = $this->practice->publish($test);

                    return back()->with('status', "Published to {$n} student(s). They sign in with their practice PIN.");
                case 'remove':
                    abort_unless($test->status === 'draft', 422);
                    $ids = array_values(array_diff($test->question_ids, [(int) $data['question']]));
                    if (count($ids) < 3) {
                        return back()->with('error', 'A practice quiz needs at least three questions.');
                    }
                    $test->update(['question_ids' => $ids, 'question_count' => count($ids)]);
                    CbtQuestion::whereKey((int) $data['question'])->where('source', 'ai')->where('lesson_note_id', $test->lesson_note_id)->delete();

                    return back()->with('status', 'Question removed.');
                case 'redraft':
                    abort_unless($test->status === 'draft' && $test->lessonNote, 422);
                    $note = $test->lessonNote;
                    DB::transaction(function () use ($test) {
                        CbtQuestion::whereIn('id', $test->question_ids)->where('source', 'ai')->where('lesson_note_id', $test->lesson_note_id)->delete();
                        $test->delete();
                    });
                    $fresh = $this->practice->forNote($note, $request->user());

                    return redirect()->route('cbt.show', $fresh)->with('status', 'A fresh set of questions has been drafted.');
            }
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /** Practice PIN cards for one arm: each student keeps theirs for the whole session. */
    public function cards(Request $request, CurrentSchool $current): Response
    {
        $arm = ClassArm::with('schoolClass')->where('ulid', (string) $request->query('arm'))->firstOrFail();
        $teaches = $this->engine->pairs($request->user())->keys()->contains(fn ($p) => str_starts_with($p, $arm->school_class_id.'|'));
        abort_unless($teaches || $request->user()->can('results.override'), 403);

        $students = Enrollment::with('student')->where('class_arm_id', $arm->id)->where('academic_session_id', Term::current()?->academic_session_id)
            ->get()->pluck('student')->filter(fn ($s) => $s && $s->status === 'active')->sortBy(fn ($s) => $s->last_name.' '.$s->first_name)->values();
        $students->each->practicePin();

        return Pdf::loadView('pdf.practice-cards', [
            'school' => $current->get(), 'arm' => $arm, 'students' => $students, 'url' => route('cbt.sit.login'),
        ])->setPaper('a4')->download('practice-pins-'.str($arm->label())->slug().'.pdf');
    }

    public function settings(Request $request, CurrentSchool $current): RedirectResponse
    {
        abort_unless($request->user()->can('results.override'), 403);
        $data = $request->validate([
            'enabled' => ['boolean'], 'research' => ['boolean'], 'auto_publish' => ['boolean'],
            'questions' => ['required', 'integer', 'between:3,20'], 'duration_minutes' => ['required', 'integer', 'between:5,90'],
        ]);
        $school = $current->get();
        $school->putSettings(['practice' => [
            'enabled' => $request->boolean('enabled'), 'research' => $request->boolean('research'), 'auto_publish' => $request->boolean('auto_publish'),
            'questions' => (int) $data['questions'], 'duration_minutes' => (int) $data['duration_minutes'],
        ]]);

        return back()->with('status', 'Weekly practice settings saved.');
    }
}
