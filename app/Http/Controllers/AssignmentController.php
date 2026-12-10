<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Homework and class assignments; parents see them in the portal. */
class AssignmentController extends Controller
{
    /** The subject-arm pairs this user may set work for. */
    private function teaching(Request $request)
    {
        $staffId = Staff::where('user_id', $request->user()->id)->value('id');

        return TeacherAssignment::with(['classArm.schoolClass', 'subject'])->where('staff_id', $staffId ?? 0)->get()
            ->sortBy(fn ($t) => [$t->classArm->schoolClass->level, $t->classArm->name, $t->subject->name])->values();
    }

    public function index(Request $request): View
    {
        $all = $request->user()->can('assignments.view');

        return view('assignments.index', [
            'teaching' => $this->teaching($request),
            'assignments' => Assignment::with(['classArm.schoolClass', 'subject', 'user'])
                ->when(! $all, fn ($q) => $q->where('user_id', $request->user()->id))
                ->latest('id')->paginate(30),
        ]);
    }

    public function store(Request $request, Messenger $messenger): RedirectResponse
    {
        $data = $request->validate([
            'pair' => ['required', 'string'],
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'due_on' => ['nullable', 'date', 'after_or_equal:today'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
            'notify' => ['boolean'],
        ]);
        [$armUlid, $subjectUlid] = explode('|', $data['pair']) + [null, null];
        $arm = ClassArm::where('ulid', $armUlid)->firstOrFail();
        $subject = Subject::where('ulid', $subjectUlid)->firstOrFail();
        abort_unless($this->teaching($request)->contains(fn ($t) => $t->class_arm_id === $arm->id && $t->subject_id === $subject->id), 403);

        $assignment = Assignment::create([
            'class_arm_id' => $arm->id, 'subject_id' => $subject->id, 'user_id' => $request->user()->id,
            'title' => $data['title'], 'instructions' => $data['instructions'] ?? null, 'due_on' => $data['due_on'] ?? null,
        ]);
        if ($file = $request->file('attachment')) {
            $assignment->update(['attachment_path' => $file->store('schools/'.$assignment->school_id.'/assignments', 'local'), 'attachment_name' => $file->getClientOriginalName()]);
        }

        if ($request->boolean('notify') && $request->user()->school->hasModule('communication')) {
            $term = Term::current();
            $ids = Enrollment::where(['class_arm_id' => $arm->id, 'academic_session_id' => $term?->academic_session_id])->pluck('student_id');
            foreach (Student::whereIn('id', $ids)->where('status', 'active')->get() as $student) {
                $messenger->toGuardians($student, Templates::render('assignment', [
                    'subject' => $subject->name, 'student' => $student->first_name, 'title' => $assignment->title,
                    'due' => $assignment->due_on ? ', due '.$assignment->due_on->format('D j M') : '', 'school' => $request->user()->school->name,
                ]), 'assignment');
            }
        }

        return back()->with('status', 'Assignment posted. Parents can see it in the portal.');
    }

    public function destroy(Request $request, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->user_id === $request->user()->id || $request->user()->can('assignments.view'), 403);
        if ($assignment->attachment_path) {
            Storage::disk('local')->delete($assignment->attachment_path);
        }
        $assignment->delete();

        return back()->with('status', 'Assignment removed.');
    }

    public function attachment(Request $request, Assignment $assignment): Response
    {
        abort_unless($assignment->attachment_path, 404);

        return Storage::disk('local')->download($assignment->attachment_path, $assignment->attachment_name);
    }
}
