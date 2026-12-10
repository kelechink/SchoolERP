<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Staff;
use App\Services\People\StaffRegistrar;
use App\Support\Phone;
use App\Support\SchoolRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    /** Roles a school can give staff from this screen. */
    /** Built-in staff roles; schools may add their own (see SchoolRoles). */
    public const STAFF_ROLES = ['proprietor', 'principal', 'bursar', 'finance_manager', 'accountant', 'cashier', 'admin_officer', 'class_teacher', 'subject_teacher', 'storekeeper'];

    public function index(Request $request): View
    {
        $term = $request->string('q')->trim()->value();

        $staff = Staff::query()
            ->with(['user.roles', 'department'])
            ->when($request->filled('department'), fn ($q) => $q->whereHas('department', fn ($d) => $d->where('ulid', $request->string('department'))))
            ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")->orWhere('staff_no', 'like', "%{$term}%")))
            ->where('status', $request->string('status')->value() ?: 'active')
            ->orderBy('first_name')
            ->paginate(50)
            ->withQueryString();

        return view('staff.index', ['staff' => $staff, 'departments' => Department::orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('staff.create', ['member' => new Staff(['employment_type' => 'full_time']), 'roles' => $this->roleOptions()]);
    }

    public function store(Request $request, StaffRegistrar $registrar): RedirectResponse
    {
        $data = $this->validated($request);
        $roles = $request->validate([
            'roles' => ['array'],
            'roles.*' => [Rule::in(SchoolRoles::staffNames())],
        ])['roles'] ?? [];

        if ($roles && empty($data['email'])) {
            return back()->withInput()->withErrors(['email' => 'An email is needed to give this person a login.']);
        }

        $member = $registrar->register($data, $roles);

        return redirect()->route('staff.show', $member)->with('status', $member->user
            ? "{$member->fullName()} added; an invite was sent to {$member->email}."
            : "{$member->fullName()} added.");
    }

    public function show(Staff $staff): View
    {
        $staff->load(['user.roles', 'assignments.subject', 'assignments.classArm.schoolClass', 'classArms.schoolClass']);

        return view('staff.show', ['member' => $staff, 'roles' => $this->roleOptions()]);
    }

    public function edit(Staff $staff): View
    {
        return view('staff.edit', ['member' => $staff]);
    }

    public function update(Request $request, Staff $staff): RedirectResponse
    {
        $staff->update($this->validated($request, $staff));

        return redirect()->route('staff.show', $staff)->with('status', 'Staff record saved.');
    }

    public function updateLogin(Request $request, Staff $staff, StaffRegistrar $registrar): RedirectResponse
    {
        abort_unless($request->user()->can('staff.manage') && $request->user()->can('users.manage'), 403);

        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::in(SchoolRoles::staffNames())],
        ]);

        // Only a proprietor may create another proprietor.
        if (in_array('proprietor', $data['roles'], true) && ! $request->user()->hasRole('proprietor')) {
            abort(403, 'Only a proprietor can grant the proprietor role.');
        }

        $user = $registrar->giveLogin($staff, $data['roles'], invite: ! $staff->user);

        activity()->performedOn($user)->withProperties(['roles' => $data['roles']])->event('roles_changed')->log('Roles changed');

        return back()->with('status', 'Login and roles saved.');
    }

    public function exit(Request $request, Staff $staff, StaffRegistrar $registrar): RedirectResponse
    {
        abort_unless($request->user()->can('staff.manage'), 403);

        $data = $request->validate([
            'exited_on' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $registrar->exit($staff, $data['exited_on'], $data['reason']);

        return redirect()->route('staff.show', $staff)->with('status', "{$staff->fullName()} exited; their login is disabled.");
    }

    private function validated(Request $request, ?Staff $staff = null): array
    {
        abort_unless($request->user()->can('staff.manage'), 403);

        $request->merge(['phone' => $request->filled('phone') ? (Phone::normalize($request->input('phone')) ?? $request->input('phone')) : null]);

        return $request->validate([
            'staff_no' => ['nullable', 'string', 'max:30', Rule::unique('staff')->where('school_id', $request->user()->school_id)->ignore($staff?->id)],
            'title' => ['nullable', 'string', 'max:20'],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'other_names' => ['nullable', 'string', 'max:60'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'phone' => ['nullable', 'regex:/^\+\d{8,15}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:80'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('school_id', $request->user()->school_id)],
            'employment_type' => ['required', Rule::in(array_keys(Staff::EMPLOYMENT_TYPES))],
            'started_on' => ['nullable', 'date'],
            'qualifications' => ['nullable', 'string', 'max:1000'],
            'trcn_number' => ['nullable', 'string', 'max:40'],
        ], ['phone.regex' => 'Enter a valid phone number.']);
    }

    /** @return array<string, string> */
    private function roleOptions(): array
    {
        return SchoolRoles::staffOptions();
    }
}
