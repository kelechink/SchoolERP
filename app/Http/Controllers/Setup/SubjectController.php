<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function index(): View
    {
        return view('setup.subjects', [
            'subjects' => Subject::orderBy('name')->get(),
            'classes' => SchoolClass::with('subjects')->orderBy('level')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('subjects')->where('school_id', $request->user()->school_id)],
            'code' => ['nullable', 'string', 'max:20'],
        ]);

        Subject::create($data);

        return back()->with('status', "{$data['name']} added.");
    }

    public function updateClass(Request $request, SchoolClass $class): RedirectResponse
    {
        $data = $request->validate([
            'subjects' => ['array'],
            'subjects.*' => [Rule::exists('subjects', 'id')->where('school_id', $class->school_id)],
            'optional' => ['array'],
        ]);

        $optional = array_map('intval', $data['optional'] ?? []);

        $class->subjects()->sync(collect($data['subjects'] ?? [])->mapWithKeys(fn ($id) => [(int) $id => [
            'school_id' => $class->school_id,
            'is_optional' => in_array((int) $id, $optional, true),
        ]])->all());

        return back()->with('status', "Subjects for {$class->name} saved.");
    }
}
