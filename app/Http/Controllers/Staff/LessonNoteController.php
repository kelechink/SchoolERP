<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\LessonNote;
use App\Models\SchemeOfWork;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\Term;
use App\Services\Teaching\LessonNoteDrafter;
use App\Services\Teaching\LessonPlanning;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use RuntimeException;

/**
 * Weekly lesson notes: teachers submit one per class, subject and week; the
 * head of their department or the principal approves it or returns it with
 * a note. The week's topic comes from the approved scheme of work.
 */
class LessonNoteController extends Controller
{
    public function __construct(private LessonPlanning $planning) {}

    public function index(Request $request): View
    {
        $me = Staff::where('user_id', $request->user()->id)->first();
        $reviewer = $this->planning->isReviewer($request->user());
        $term = Term::current();
        $pairs = $this->planning->pairs($me);

        // Approved scheme topics, so the form can fill in this week's topic.
        $plan = $term && $me ? SchemeOfWork::with('weeks')->where(['term_id' => $term->id, 'status' => 'approved'])->get()
            ->filter(fn ($s) => $pairs->has($s->school_class_id.'|'.$s->subject_id))
            ->mapWithKeys(fn ($s) => [$s->school_class_id.'|'.$s->subject_id => $s->weeks->mapWithKeys(fn ($w) => [$w->week => ['topic' => $w->topic, 'objectives' => $w->objectives]])]) : collect();

        $notes = LessonNote::with(['staff', 'schoolClass', 'subject'])
            ->where(function ($q) use ($me, $reviewer, $request) {
                $q->where('staff_id', $me?->id ?? 0);
                if ($reviewer) {
                    $q->orWhere(fn ($r) => $this->planning->reviewable($r, $request->user()));
                }
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest('week_starting')->latest('id')->paginate(30)->withQueryString();

        return view('lesson-notes.index', [
            'me' => $me, 'pairs' => $pairs, 'notes' => $notes, 'reviewer' => $reviewer, 'plan' => $plan,
            'canDraft' => app(CurrentSchool::class)->get()->hasModule('ai_insights'),
            'term' => $term, 'thisWeek' => $term ? $this->planning->weekOf($term, now()) : null,
            'termStart' => $term?->starts_on?->startOfWeek()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = Staff::where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->validate([
            'pair' => ['required', 'string'],
            'week_starting' => ['required', 'date'],
            'topic' => ['required', 'string', 'max:200'],
            'objectives' => ['nullable', 'string', 'max:2000'],
            'content' => ['required', 'string', 'max:20000'],
        ]);
        abort_unless($this->planning->pairs($me)->has($data['pair']), 403);
        [$classId, $subjectId] = array_map('intval', explode('|', $data['pair']));
        $term = Term::current();

        LessonNote::create([
            'staff_id' => $me->id, 'school_class_id' => $classId, 'subject_id' => $subjectId,
            'week_starting' => $data['week_starting'], 'week_no' => $term ? $this->planning->weekOf($term, Carbon::parse($data['week_starting'])) : null,
            'topic' => $data['topic'], 'objectives' => $data['objectives'] ?? null,
            'content' => $data['content'], 'status' => 'submitted',
        ]);

        return back()->with('status', 'Lesson note submitted for review.');
    }

    /**
     * "Draft with AI": the form comes back with a lesson plan written for the
     * class, subject and topic chosen. The teacher edits it, then submits.
     */
    public function draft(Request $request, LessonNoteDrafter $drafter): RedirectResponse
    {
        $me = Staff::where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->validate([
            'pair' => ['required', 'string'],
            'week_starting' => ['required', 'date'],
            'topic' => ['required', 'string', 'max:200'],
            'objectives' => ['nullable', 'string', 'max:2000'],
        ], ['topic.required' => 'Type the topic first, then press Draft with AI.']);
        abort_unless($this->planning->pairs($me)->has($data['pair']), 403);
        [$classId, $subjectId] = array_map('intval', explode('|', $data['pair']));
        $term = Term::current();
        $week = $term ? $this->planning->weekOf($term, Carbon::parse($data['week_starting'])) : null;

        try {
            $content = $drafter->draft(SchoolClass::findOrFail($classId), Subject::findOrFail($subjectId), $data['topic'], $data['objectives'] ?? null, $week);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['content' => $e->getMessage()]);
        }
        activity()->causedBy($request->user())->event('ai_lesson_draft')->withProperties(['pair' => $data['pair'], 'topic' => $data['topic']])->log('AI lesson note draft');

        return back()->withInput($data + ['content' => $content])
            ->with('status', 'Draft ready below. Read it, change what you need for your class, then press Submit.');
    }

    public function show(Request $request, LessonNote $note): View
    {
        $note->load(['staff', 'schoolClass', 'subject', 'reviewer']);
        abort_unless($note->staff->user_id === $request->user()->id || $this->planning->canReview($request->user(), $note->staff), 403);
        $term = Term::current();
        $planned = $term && $note->week_no ? SchemeOfWork::where(['term_id' => $term->id, 'school_class_id' => $note->school_class_id, 'subject_id' => $note->subject_id])
            ->first()?->weeks()->where('week', $note->week_no)->first() : null;

        return view('lesson-notes.show', ['note' => $note, 'planned' => $planned,
            'canReview' => $note->status === 'submitted' && $this->planning->canReview($request->user(), $note->staff)]);
    }

    public function review(Request $request, LessonNote $note): RedirectResponse
    {
        abort_unless($note->status === 'submitted' && $this->planning->canReview($request->user(), $note->staff), 403);
        $data = $request->validate(['status' => ['required', 'in:approved,returned'], 'review_note' => ['nullable', 'required_if:status,returned', 'string', 'max:2000']]);
        $note->update($data + ['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return redirect()->route('lesson-notes.index')->with('status', 'Lesson note '.$data['status'].'.');
    }

    /** A returned note can be corrected and resubmitted. */
    public function update(Request $request, LessonNote $note): RedirectResponse
    {
        abort_unless($note->staff->user_id === $request->user()->id && $note->status === 'returned', 403);
        $data = $request->validate(['topic' => ['required', 'string', 'max:200'], 'objectives' => ['nullable', 'string', 'max:2000'], 'content' => ['required', 'string', 'max:20000']]);
        $note->update($data + ['status' => 'submitted']);

        return redirect()->route('lesson-notes.index')->with('status', 'Resubmitted.');
    }
}
