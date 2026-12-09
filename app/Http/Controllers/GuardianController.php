<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\People\StudentRegistrar;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GuardianController extends Controller
{
    public function index(Request $request): View
    {
        $term = $request->string('q')->trim()->value();
        $phone = $term ? Phone::normalize($term) : null;

        $guardians = Guardian::query()
            ->withCount('students')
            ->when($term, fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->when($phone, fn ($p) => $p->orWhere('phone', $phone))))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return view('guardians.index', ['guardians' => $guardians]);
    }

    public function show(Guardian $guardian): View
    {
        return view('guardians.show', ['guardian' => $guardian->load('students.currentEnrollment.classArm.schoolClass')]);
    }

    public function edit(Guardian $guardian): View
    {
        return view('guardians.edit', ['guardian' => $guardian]);
    }

    public function update(Request $request, Guardian $guardian): RedirectResponse
    {
        abort_unless($request->user()->can('guardians.manage'), 403);

        $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^\+\d{8,15}$/', Rule::unique('guardians')->where('school_id', $guardian->school_id)->ignore($guardian->id)],
            'alt_phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'occupation' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
        ], ['phone.regex' => 'Enter a valid phone number.', 'phone.unique' => 'Another parent already uses this number.']);

        $guardian->update($data);

        return redirect()->route('guardians.show', $guardian)->with('status', 'Parent saved.');
    }

    /** Link a parent to a student by phone (creates the parent if new). */
    public function attach(Request $request, Student $student, StudentRegistrar $registrar): RedirectResponse
    {
        abort_unless($request->user()->can('guardians.manage'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', function ($a, $v, $fail) {
                if (! Phone::isValid($v)) {
                    $fail('Enter a valid phone number.');
                }
            }],
            'email' => ['nullable', 'email'],
            'relationship' => ['required', Rule::in(['father', 'mother', 'guardian', 'parent', 'sponsor'])],
        ]);

        $guardian = $registrar->linkGuardian($student, $data, $student->guardians()->doesntExist());

        return back()->with('status', "{$guardian->name} linked.");
    }

    public function detach(Request $request, Student $student, Guardian $guardian): RedirectResponse
    {
        abort_unless($request->user()->can('guardians.manage'), 403);

        $student->guardians()->detach($guardian->id);

        return back()->with('status', "{$guardian->name} unlinked.");
    }
}
