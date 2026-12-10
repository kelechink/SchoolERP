<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Photo day: take each child's picture class by class on a phone, or upload
 * a batch of files named by admission number (GHS-2026-0001.jpg).
 */
class StudentPhotoController extends Controller
{
    public function index(Request $request): View
    {
        $arms = ClassArm::with('schoolClass')->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name]);
        $armId = $request->integer('arm') ?: $arms->first()?->id;
        $session = AcademicSession::current();
        $students = $armId ? Student::active()
            ->whereHas('enrollments', fn ($e) => $e->where(['class_arm_id' => $armId, 'academic_session_id' => $session?->id]))
            ->orderBy('last_name')->orderBy('first_name')->get() : collect();

        return view('students.photos', [
            'arms' => $arms->mapWithKeys(fn ($a) => [$a->id => $a->label()]),
            'armId' => $armId,
            'students' => $students,
            'missing' => Student::active()->whereNull('photo_path')->count(),
        ]);
    }

    /** One child's photo, from the phone camera (already shrunk in the browser). */
    public function store(Request $request, Student $student): JsonResponse|RedirectResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        self::save($student, $request->file('photo'));

        return $request->expectsJson()
            ? response()->json(['url' => route('students.photo', $student).'?v='.Str::random(6)])
            : back()->with('status', 'Photo saved for '.$student->fullName().'.');
    }

    /** Many files at once, matched to students by admission number in the file name. */
    public function bulk(Request $request): RedirectResponse
    {
        $request->validate([
            'photos' => ['required', 'array', 'max:200'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], ['photos.*.max' => 'Each photo must be under 2 MB.']);

        $byNumber = Student::whereNotNull('admission_no')->get(['id', 'ulid', 'school_id', 'admission_no', 'photo_path'])
            ->keyBy(fn ($s) => self::key($s->admission_no));
        $saved = 0;
        $unmatched = [];
        foreach ($request->file('photos') as $file) {
            $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $student = $byNumber->get(self::key($name));
            if (! $student) {
                $unmatched[] = $file->getClientOriginalName();

                continue;
            }
            self::save($student, $file);
            $saved++;
        }

        $msg = $saved.' photo(s) saved.';
        if ($unmatched) {
            $msg .= ' Not matched to an admission number: '.implode(', ', array_slice($unmatched, 0, 10)).(count($unmatched) > 10 ? ' and '.(count($unmatched) - 10).' more' : '').'.';
        }

        return back()->with($unmatched ? 'error' : 'status', $msg);
    }

    /** "GHS/2026/0001", "ghs-2026-0001" and "GHS_2026_0001" all match. */
    public static function key(string $admissionNo): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $admissionNo));
    }

    public static function save(Student $student, UploadedFile $file): void
    {
        $old = $student->photo_path;
        $path = $file->storeAs('schools/'.$student->school_id.'/students', $student->ulid.'-'.Str::random(8).'.'.$file->extension(), 'local');
        $student->update(['photo_path' => $path]);
        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }
    }
}
