<?php

namespace App\Http\Controllers\Results;

use App\Exports\BroadsheetExport;
use App\Http\Controllers\Controller;
use App\Models\ClassArm;
use App\Models\ResultComment;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\ScoreAudit;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Services\Insights\CommentDrafter;
use App\Services\Results\CommentSuggester;
use App\Services\Results\ResultCalculator;
use App\Services\Results\ResultWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BroadsheetController extends Controller
{
    public static function term(Request $request): Term
    {
        $term = $request->filled('term') ? Term::where('ulid', $request->string('term'))->first() : Term::current();
        abort_if($term === null, 404, 'No current term.');

        return $term;
    }

    /** @return array<string, mixed> */
    public static function sheet(Term $term, ClassArm $arm): array
    {
        $arm->loadMissing('schoolClass.subjects');
        $results = SubjectResult::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->get();
        $summaries = ResultSummary::with('student')->where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->get()
            ->sortBy(fn ($s) => [$s->position ?? 9999, $s->student->last_name]);
        $subjectIds = $results->pluck('subject_id')->unique();

        return [
            'subjects' => $arm->schoolClass->subjects->whereIn('id', $subjectIds)->values(),
            'cells' => $results->mapWithKeys(fn ($r) => [$r->student_id.'|'.$r->subject_id => $r]),
            'summaries' => $summaries->values(),
        ];
    }

    public function show(Request $request, ClassArm $arm, ResultWorkflow $workflow, CommentSuggester $suggester): View
    {
        $term = self::term($request);
        $publication = ResultPublication::for($term, $arm);

        return view('results.broadsheet', self::sheet($term, $arm) + [
            'term' => $term,
            'terms' => Term::with('academicSession')->orderByDesc('starts_on')->get(),
            'arm' => $arm,
            'publication' => $publication,
            'comments' => ResultComment::where('term_id', $term->id)->get()->keyBy('student_id'),
            'canPublish' => $workflow->canPublish($request->user()),
            'suggester' => $suggester,
            'audits' => ScoreAudit::with(['score.student', 'score.subject', 'user'])
                ->whereHas('score', fn ($q) => $q->where(['term_id' => $term->id, 'class_arm_id' => $arm->id]))
                ->where('after_publication', true)->latest('id')->limit(50)->get(),
        ]);
    }

    public function compute(Request $request, ClassArm $arm, ResultCalculator $calculator): RedirectResponse
    {
        $calculator->compute(self::term($request), $arm);

        return back()->with('status', 'Results computed.');
    }

    public function export(Request $request, ClassArm $arm): BinaryFileResponse
    {
        $term = self::term($request);
        activity()->event('exported')->withProperties(['arm' => $arm->label(), 'term' => $term->name])->log('Broadsheet exported');

        return Excel::download(new BroadsheetExport($term, $arm), 'broadsheet-'.str($arm->label())->slug().'.xlsx');
    }

    public function comments(Request $request, ClassArm $arm): RedirectResponse
    {
        abort_unless($request->user()->can('results.approve'), 403);
        $term = self::term($request);
        abort_if(ResultPublication::isLocked($term->id, $arm->id), 422, 'Results are published.');

        $ids = ResultSummary::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])->pluck('student_id')->all();
        $data = $request->validate(['comments' => ['array'], 'comments.*' => ['nullable', 'string', 'max:500']]);

        foreach ($data['comments'] ?? [] as $studentId => $comment) {
            if (in_array((int) $studentId, $ids, true)) {
                ResultComment::updateOrCreate(['student_id' => $studentId, 'term_id' => $term->id],
                    ['principal_comment' => $comment, 'principal_user_id' => $request->user()->id, 'principal_draft' => null]);
            }
        }

        return back()->with('status', "Principal's comments saved.");
    }

    /** AI drafts of the principal's comments, shown in the boxes until saved. */
    public function draftComments(Request $request, ClassArm $arm, CommentDrafter $drafter): RedirectResponse
    {
        abort_unless($request->user()->can('results.approve'), 403);
        $term = self::term($request);
        abort_if(ResultPublication::isLocked($term->id, $arm->id), 422, 'Results are published.');
        $result = $drafter->draft($term, $arm, 'principal');

        return back()->with('status', "Drafted {$result['drafted']} principal's comments. Review them, then save to approve.");
    }

    public function approve(Request $request, ClassArm $arm, ResultWorkflow $workflow): RedirectResponse
    {
        $workflow->approve($request->user(), self::term($request), $arm);

        return back()->with('status', 'Results approved.');
    }

    public function publish(Request $request, ClassArm $arm, ResultWorkflow $workflow): RedirectResponse
    {
        $workflow->publish($request->user(), self::term($request), $arm);

        return back()->with('status', 'Results published. Scores are now locked.');
    }

    public function reopen(Request $request, ClassArm $arm, ResultWorkflow $workflow): RedirectResponse
    {
        $workflow->reopen($request->user(), self::term($request), $arm);

        return back()->with('status', 'Results sent back to draft.');
    }
}
