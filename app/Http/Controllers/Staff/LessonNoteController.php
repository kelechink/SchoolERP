<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\LessonNote;
use App\Models\Staff;
use App\Models\TeacherAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Weekly lesson notes: teachers submit, the principal approves or returns with a note. */
class LessonNoteController extends Controller
{
    public function index(Request $request): View
    {
        $me = Staff::where('user_id', $request->user()->id)->first();
        $reviewer = $request->user()->can('lesson_notes.review');

        return view('lesson-notes.index', [
            'me' => $me,
            'pairs' => $me ? TeacherAssignment::with(['classArm.schoolClass', 'subject'])->where('staff_id', $me->id)->get()
                ->unique(fn ($t) => $t->classArm->school_class_id.'|'.$t->subject_id)
                ->mapWithKeys(fn ($t) => [$t->classArm->school_class_id.'|'.$t->subject_id => $t->classArm->schoolClass->name.' · '.$t->subject->name]) : collect(),
            'notes' => LessonNote::with(['staff', 'schoolClass', 'subject'])
                ->when(! $reviewer, fn ($q) => $q->where('staff_id', $me?->id ?? 0))
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->latest('week_starting')->latest('id')->paginate(30)->withQueryString(),
            'reviewer' => $reviewer,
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
        [$classId, $subjectId] = array_map('intval', explode('|', $data['pair']) + [0, 0]);
        abort_unless(TeacherAssignment::where(['staff_id' => $me->id, 'subject_id' => $subjectId])
            ->whereHas('classArm', fn ($q) => $q->where('school_class_id', $classId))->exists(), 403);

        LessonNote::create([
            'staff_id' => $me->id, 'school_class_id' => $classId, 'subject_id' => $subjectId,
            'week_starting' => $data['week_starting'], 'topic' => $data['topic'], 'objectives' => $data['objectives'] ?? null,
            'content' => $data['content'], 'status' => 'submitted',
        ]);

        return back()->with('status', 'Lesson note submitted for review.');
    }

    public function show(Request $request, LessonNote $note): View
    {
        abort_unless($request->user()->can('lesson_notes.review') || $note->staff->user_id === $request->user()->id, 403);

        return view('lesson-notes.show', ['note' => $note->load(['staff', 'schoolClass', 'subject', 'reviewer'])]);
    }

    public function review(Request $request, LessonNote $note): RedirectResponse
    {
        abort_unless($request->user()->can('lesson_notes.review'), 403);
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
