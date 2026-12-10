<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\ClassArm;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Services\StandardStructure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Classes, arms, class teachers and subject teacher assignments. */
class ClassController extends Controller
{
    public function index(): View
    {
        return view('setup.classes', [
            'sections' => Section::with(['classes.arms.classTeacher'])->orderBy('sort')->get(),
            'staff' => Staff::active()->orderBy('first_name')->get(),
            'namings' => collect(StandardStructure::NAMING)->map(fn ($n) => $n['label']),
            'hasStandard' => SchoolClass::whereNotNull('standard_key')->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $schoolId = $request->user()->school_id;
        $data = $request->validate([
            'section_id' => ['required', Rule::exists('sections', 'id')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:40', Rule::unique('school_classes')->where('school_id', $schoolId)],
            'national_code' => ['nullable', 'string', 'max:20'],
            'is_final' => ['boolean'],
        ]);

        SchoolClass::create($data + ['level' => (SchoolClass::max('level') ?? 0) + 1]);

        return back()->with('status', "{$data['name']} added.");
    }

    /** Rename a class or change its export code and graduating flag. */
    public function update(Request $request, SchoolClass $class): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('school_classes')->where('school_id', $class->school_id)->ignore($class->id)],
            'national_code' => ['nullable', 'string', 'max:20'],
            'is_final' => ['boolean'],
        ]);

        $old = $class->name;
        $class->update($data + ['is_final' => $request->boolean('is_final')]);

        return back()->with('status', $old === $class->name ? "{$class->name} saved." : "{$old} is now called {$class->name}.");
    }

    /** Rename every standard class to a naming style. */
    public function naming(Request $request, StandardStructure $structure): RedirectResponse
    {
        $data = $request->validate(['style' => ['required', Rule::in(array_keys(StandardStructure::NAMING))]]);
        $count = $structure->rename($data['style']);

        return back()->with('status', "{$count} classes renamed.");
    }

    public function storeArm(Request $request, SchoolClass $class): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:20', Rule::unique('class_arms')->where('school_class_id', $class->id)],
        ]);

        $class->arms()->create($data);

        return back()->with('status', "{$class->name} {$data['name']} added.");
    }

    public function updateArm(Request $request, ClassArm $arm): RedirectResponse
    {
        $data = $request->validate([
            'class_teacher_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $arm->school_id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $arm->update($data);

        return back()->with('status', $arm->label().' saved.');
    }

    public function destroyArm(ClassArm $arm): RedirectResponse
    {
        if ($arm->enrollments()->exists()) {
            return back()->with('error', 'This arm has students. Move them first.');
        }

        $arm->delete();

        return back()->with('status', 'Arm removed.');
    }

    /** Subject teachers for one arm. */
    public function teachers(ClassArm $arm): View
    {
        $arm->load(['schoolClass.subjects', 'teacherAssignments']);

        return view('setup.teachers', [
            'arm' => $arm,
            'assigned' => $arm->teacherAssignments->pluck('staff_id', 'subject_id'),
            'staff' => Staff::active()->orderBy('first_name')->get(),
        ]);
    }

    public function updateTeachers(Request $request, ClassArm $arm): RedirectResponse
    {
        $subjectIds = $arm->schoolClass->subjects()->pluck('subjects.id')->all();
        $data = $request->validate([
            'teachers' => ['array'],
            'teachers.*' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $arm->school_id)],
        ]);

        foreach ($data['teachers'] ?? [] as $subjectId => $staffId) {
            abort_unless(in_array((int) $subjectId, $subjectIds, true), 422);

            if ($staffId) {
                TeacherAssignment::updateOrCreate(
                    ['class_arm_id' => $arm->id, 'subject_id' => $subjectId],
                    ['staff_id' => $staffId],
                );
            } else {
                TeacherAssignment::where('class_arm_id', $arm->id)->where('subject_id', $subjectId)->delete();
            }
        }

        return back()->with('status', 'Subject teachers saved for '.$arm->label().'.');
    }
}
