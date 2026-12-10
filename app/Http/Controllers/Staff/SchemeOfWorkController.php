<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\SchemeOfWork;
use App\Models\Staff;
use App\Models\Term;
use App\Services\Teaching\LessonPlanning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Termly schemes of work: for each class and subject a teacher plans the
 * topic for every week of the term, then submits it. The head of their
 * department (or the principal) approves it or returns it with a comment.
 * Weekly lesson notes then pick up each week's topic from it.
 */
class SchemeOfWorkController extends Controller
{
    public function __construct(private LessonPlanning $planning) {}

    private function me(Request $request): ?Staff
    {
        return Staff::where('user_id', $request->user()->id)->first();
    }

    public function index(Request $request): View
    {
        $me = $this->me($request);
        $term = Term::current();
        $pairs = $this->planning->pairs($me);
        $mine = $me ? SchemeOfWork::with(['schoolClass', 'subject'])->where(['staff_id' => $me->id, 'term_id' => $term?->id])->get() : collect();

        return view('lesson-notes.schemes', [
            'term' => $term,
            'pairs' => $pairs,
            // Each class and subject the teacher teaches, with its scheme if started.
            'mine' => $pairs->map(fn ($label, $key) => ['key' => $key, 'label' => $label,
                'scheme' => $mine->first(fn ($s) => $s->school_class_id.'|'.$s->subject_id === $key)]),
            'toReview' => $this->planning->isReviewer($request->user())
                ? $this->planning->reviewable(SchemeOfWork::with(['schoolClass', 'subject', 'staff'])->where('term_id', $term?->id), $request->user())
                    ->whereIn('status', $request->query('all') ? array_keys(SchemeOfWork::STATUSES) : ['submitted'])->orderBy('updated_at')->get()
                : null,
        ]);
    }

    /** Start (or open) the scheme for one class and subject this term. */
    public function store(Request $request): RedirectResponse
    {
        $me = $this->me($request) ?? abort(403);
        $term = Term::current() ?? abort(404);
        $data = $request->validate(['pair' => ['required', 'string'], 'copy' => ['nullable', 'boolean']]);
        abort_unless($this->planning->pairs($me)->has($data['pair']), 403);
        [$classId, $subjectId] = array_map('intval', explode('|', $data['pair']));

        $existing = SchemeOfWork::where(['term_id' => $term->id, 'school_class_id' => $classId, 'subject_id' => $subjectId])->first();
        if ($existing) {
            return redirect()->route('schemes.show', $existing);
        }

        $scheme = DB::transaction(function () use ($me, $term, $classId, $subjectId, $request) {
            $scheme = SchemeOfWork::create(['term_id' => $term->id, 'school_class_id' => $classId, 'subject_id' => $subjectId, 'staff_id' => $me->id]);
            // Start from the same term number last session, if there is an approved one.
            $previous = $request->boolean('copy') ? SchemeOfWork::with('weeks')->where(['school_class_id' => $classId, 'subject_id' => $subjectId, 'status' => 'approved'])
                ->whereHas('term', fn ($q) => $q->where('number', $term->number)->where('id', '!=', $term->id))->latest('id')->first() : null;
            foreach ($previous?->weeks ?? [] as $w) {
                $scheme->weeks()->create($w->only(['week', 'topic', 'objectives', 'resources']));
            }

            return $scheme;
        });

        return redirect()->route('schemes.show', $scheme)->with('status', $scheme->weeks()->exists() ? 'Started from last session\'s approved scheme. Check each week.' : 'Scheme started. Plan each week, then submit it.');
    }

    public function show(Request $request, SchemeOfWork $scheme): View
    {
        $scheme->load(['term', 'schoolClass', 'subject', 'staff', 'reviewer', 'weeks']);
        $isAuthor = $scheme->staff->user_id === $request->user()->id;
        abort_unless($isAuthor || $this->planning->canReview($request->user(), $scheme->staff), 403);

        return view('lesson-notes.scheme', [
            'scheme' => $scheme, 'isAuthor' => $isAuthor,
            'canReview' => $scheme->status === 'submitted' && $this->planning->canReview($request->user(), $scheme->staff),
            'weeks' => $this->planning->weeksIn($scheme->term),
        ]);
    }

    /** Save the weeks; "submit" also sends it for review. */
    public function update(Request $request, SchemeOfWork $scheme): RedirectResponse
    {
        abort_unless($scheme->staff->user_id === $request->user()->id && $scheme->isEditable(), 403);
        $max = $this->planning->weeksIn($scheme->term);
        $data = $request->validate([
            'weeks' => ['required', 'array'],
            'weeks.*.topic' => ['nullable', 'string', 'max:200'],
            'weeks.*.objectives' => ['nullable', 'string', 'max:2000'],
            'weeks.*.resources' => ['nullable', 'string', 'max:500'],
        ]);
        $rows = collect($data['weeks'])->filter(fn ($w, $n) => (int) $n >= 1 && (int) $n <= $max && filled($w['topic'] ?? null));
        $submit = $request->input('action') === 'submit';
        if ($submit && $rows->isEmpty()) {
            return back()->withInput()->withErrors(['weeks' => 'Plan at least one week before submitting.']);
        }

        DB::transaction(function () use ($scheme, $rows, $submit) {
            $scheme->weeks()->delete();
            foreach ($rows as $n => $w) {
                $scheme->weeks()->create(['week' => (int) $n, 'topic' => $w['topic'], 'objectives' => $w['objectives'] ?? null, 'resources' => $w['resources'] ?? null]);
            }
            $submit && $scheme->update(['status' => 'submitted']);
        });

        return redirect()->route($submit ? 'schemes.index' : 'schemes.show', $submit ? [] : $scheme)
            ->with('status', $submit ? 'Scheme of work sent to your head of department.' : 'Saved.');
    }

    public function review(Request $request, SchemeOfWork $scheme): RedirectResponse
    {
        abort_unless($scheme->status === 'submitted' && $this->planning->canReview($request->user(), $scheme->staff), 403);
        $data = $request->validate(['status' => ['required', 'in:approved,returned'], 'review_note' => ['nullable', 'required_if:status,returned', 'string', 'max:2000']]);
        $scheme->update($data + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        activity()->performedOn($scheme)->causedBy($request->user())->event('scheme_'.$data['status'])->log('Scheme of work '.$data['status']);

        return redirect()->route('schemes.index')->with('status', 'Scheme of work '.$data['status'].'.');
    }
}
