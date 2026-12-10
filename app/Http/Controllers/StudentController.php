<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentRequest;
use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Student;
use App\Services\Campus\CampusGroups;
use App\Services\People\StudentRegistrar;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $session = AcademicSession::current();
        $armId = $request->integer('arm') ?: null;
        $status = $request->string('status')->value() ?: 'active';

        $students = Student::query()
            ->with(['currentEnrollment.classArm.schoolClass'])
            ->search($request->string('q')->trim()->value())
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($armId, fn ($q) => $q->whereHas('enrollments', fn ($e) => $e
                ->where('class_arm_id', $armId)->where('academic_session_id', $session?->id)))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(50)
            ->withQueryString();

        return view('students.index', [
            'students' => $students,
            'arms' => $this->armOptions(),
            'total' => Student::active()->count(),
        ]);
    }

    public function create(): View
    {
        return view('students.create', ['student' => new Student, 'arms' => $this->armOptions()]);
    }

    public function store(StudentRequest $request, StudentRegistrar $registrar): RedirectResponse
    {
        abort_if(AcademicSession::current() === null, 422, 'Set the current session and term in Setup first.');

        $student = $registrar->register(
            $request->studentAttributes(),
            ClassArm::findOrFail($request->validated('class_arm_id')),
            [[
                'name' => $request->validated('guardian_name'),
                'phone' => $request->validated('guardian_phone'),
                'email' => $request->validated('guardian_email'),
                'relationship' => $request->validated('guardian_relationship'),
            ]],
        );

        $this->storePhoto($student, $request->file('photo'));

        return redirect()->route('students.show', $student)->with('status', "{$student->fullName()} admitted as {$student->admission_no}.");
    }

    public function show(Request $request, Student $student): View
    {
        $student->load(['guardians', 'enrollments.classArm.schoolClass', 'enrollments.academicSession']);

        return view('students.show', [
            'student' => $student,
            'siblings' => $student->siblings()->get(),
            'canSeeSensitive' => $request->user()->can('students.sensitive'),
            'transfers' => app(CampusGroups::class)->historyFor($student),
            'otherCampuses' => app(CampusGroups::class)->campuses(app(CurrentSchool::class)->get())->where('id', '!=', $student->school_id)->values(),
        ]);
    }

    public function edit(Student $student): View
    {
        return view('students.edit', [
            'student' => $student->load('currentEnrollment'),
            'arms' => $this->armOptions(),
        ]);
    }

    public function update(StudentRequest $request, Student $student): RedirectResponse
    {
        $student->update($request->studentAttributes());

        $arm = ClassArm::findOrFail($request->validated('class_arm_id'));
        if ($student->currentEnrollment?->class_arm_id !== $arm->id && AcademicSession::current()) {
            $student->enrollIn($arm);
        }

        $this->storePhoto($student, $request->file('photo'));

        return redirect()->route('students.show', $student)->with('status', 'Student saved.');
    }

    /** Withdraw or transfer out. Records are kept, never deleted. */
    public function leave(Request $request, Student $student): RedirectResponse
    {
        abort_unless($request->user()->can('students.manage'), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(['withdrawn', 'transferred'])],
            'left_on' => ['required', 'date', 'before_or_equal:today'],
            'left_reason' => ['required', 'string', 'max:255'],
        ]);

        $student->update($data);
        $student->currentEnrollment?->update(['status' => 'left']);

        return redirect()->route('students.show', $student)->with('status', "{$student->fullName()} marked as {$data['status']}.");
    }

    public function reinstate(Request $request, Student $student): RedirectResponse
    {
        abort_unless($request->user()->can('students.manage'), 403);

        $student->update(['status' => 'active', 'left_on' => null, 'left_reason' => null]);
        $student->currentEnrollment?->update(['status' => 'active']);

        return back()->with('status', 'Student reinstated.');
    }

    public function photo(Student $student): Response
    {
        abort_unless($student->photo_path && Storage::disk('local')->exists($student->photo_path), 404);

        return Storage::disk('local')->response($student->photo_path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    public function idCard(Student $student, CurrentSchool $current): Response
    {
        $student->load('currentEnrollment.classArm.schoolClass');

        return Pdf::loadView('pdf.id-card', [
            'school' => $current->get(),
            'student' => $student,
            'logo' => $this->dataUri($current->get()->logo_path),
            'photo' => $this->dataUri($student->photo_path),
        ])->setPaper([0, 0, 243, 153]) // CR80 card, 85.6 × 54 mm
            ->download('id-card-'.Str::slug($student->admission_no).'.pdf');
    }

    private function storePhoto(Student $student, ?UploadedFile $file): void
    {
        if (! $file) {
            return;
        }

        $path = $file->storeAs('schools/'.$student->school_id.'/students', $student->ulid.'-'.Str::random(8).'.'.$file->extension(), 'local');
        $student->update(['photo_path' => $path]);
    }

    private function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:'.Storage::disk('local')->mimeType($path).';base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    /** @return array<int, string> */
    private function armOptions(): array
    {
        return ClassArm::with('schoolClass')->get()
            ->sortBy(fn ($a) => [$a->schoolClass->level, $a->name])
            ->mapWithKeys(fn ($a) => [$a->id => $a->label()])
            ->all();
    }
}
