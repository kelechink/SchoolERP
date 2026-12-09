<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Departments: where each staff member works, and who heads it. */
class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('departments.index', [
            'departments' => Department::with('head')->withCount(['staff' => fn ($q) => $q->where('status', 'active')])
                ->orderByRaw("case kind when 'management' then 1 when 'finance' then 2 when 'administration' then 3 when 'academic' then 4 else 5 end")
                ->orderBy('name')->get(),
            'unassigned' => Staff::where('status', 'active')->whereNull('department_id')->count(),
        ]);
    }

    public function show(Department $department): View
    {
        return view('departments.show', [
            'department' => $department->load('head'),
            'members' => $department->staff()->with('user.roles')->where('status', 'active')->orderBy('first_name')->get(),
            'others' => Staff::where('status', 'active')->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', '!=', $department->id))
                ->orderBy('first_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $department = Department::create($this->validated($request));

        return redirect()->route('departments.show', $department)->with('status', 'Department created.');
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $data = $this->validated($request, $department);
        if (($data['head_staff_id'] ?? null) && Staff::find($data['head_staff_id'])->department_id !== $department->id) {
            Staff::whereKey($data['head_staff_id'])->update(['department_id' => $department->id]); // the head belongs to the department
        }
        $department->update($data);

        return back()->with('status', 'Department saved.');
    }

    /** Move staff into this department. */
    public function members(Request $request, Department $department): RedirectResponse
    {
        $data = $request->validate([
            'staff' => ['required', 'array'],
            'staff.*' => [Rule::exists('staff', 'id')->where('school_id', $request->user()->school_id)],
        ]);
        Staff::whereIn('id', $data['staff'])->update(['department_id' => $department->id]);
        Department::whereIn('head_staff_id', $data['staff'])->where('id', '!=', $department->id)->update(['head_staff_id' => null]);
        activity()->performedOn($department)->event('members_added')->withProperties(['staff' => $data['staff']])->log('Staff moved into '.$department->name);

        return back()->with('status', count($data['staff']).' staff moved into '.$department->name.'.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        abort_if($department->staff()->exists(), 422, 'Move this department\'s staff elsewhere first.');
        $department->delete();

        return redirect()->route('departments.index')->with('status', 'Department removed.');
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $sid = $request->user()->school_id;

        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('departments')->where('school_id', $sid)->ignore($department?->id)],
            'code' => ['nullable', 'string', 'max:12'],
            'kind' => ['required', Rule::in(array_keys(Department::KINDS))],
            'head_staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $sid)->where('status', 'active')],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
