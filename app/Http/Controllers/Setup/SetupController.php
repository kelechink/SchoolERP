<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Services\StandardStructure;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The setup wizard hub: a getting-started checklist and the one-click Nigerian structure. */
class SetupController extends Controller
{
    public function index(CurrentSchool $current): View
    {
        $school = $current->get();

        $steps = [
            ['Session and term dates', AcademicSession::where('is_current', true)->exists(), route('setup.sessions')],
            ['Sections, classes and arms', ClassArm::exists(), route('setup.classes')],
            ['Subjects per class', Subject::exists(), route('setup.subjects')],
            ['Grading scale and CA/exam weighting', Section::whereNotNull('grading_scale_id')->exists(), route('setup.sections')],
            ['Behaviour and skills on report cards', isset($school->settings['traits']), route('setup.traits')],
            ['Branding and school rules', $school->logo_path !== null, route('setup.branding')],
            ['Staff added', Staff::exists(), route('staff.index')],
            ['Teachers assigned to subjects', TeacherAssignment::exists(), route('setup.classes')],
            ['Students imported', Student::exists(), route('students.index')],
            ['Parents linked', Guardian::exists(), route('guardians.index')],
        ];

        return view('setup.index', [
            'steps' => $steps,
            'hasStructure' => SchoolClass::exists(),
            'sections' => StandardStructure::SECTIONS,
            'namings' => collect(StandardStructure::NAMING)->map(fn ($n) => $n['label']),
            'formulas' => collect(StandardStructure::FORMULAS)->map(fn ($f) => $f[0]),
        ]);
    }

    public function applyStandard(Request $request, StandardStructure $structure): RedirectResponse
    {
        $data = $request->validate([
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => [Rule::in(array_keys(StandardStructure::SECTIONS))],
            'arms' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9 ,]+$/'],
            'start_year' => ['required', 'integer', 'between:2020,2100'],
            'naming' => ['nullable', Rule::in(array_keys(StandardStructure::NAMING))],
            'formula' => ['nullable', Rule::in(array_keys(StandardStructure::FORMULAS))],
        ]);

        $arms = collect(explode(',', $data['arms']))->map(fn ($a) => trim($a))->filter()->unique()->values()->all();

        $structure->apply($data['sections'], $arms, (int) $data['start_year'], $data['naming'] ?? 'nigerian', $data['formula'] ?? 'ca40');

        return redirect()->route('setup.index')->with('status', 'Standard structure created. Review each step below and adjust anything that differs at your school.');
    }
}
