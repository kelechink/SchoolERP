<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RolePermissions;
use App\Support\SchoolRoles;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every role at the school, what it can do, and who holds it. The proprietor
 * (roles.manage) can change what a built-in role does, reset it, and create
 * or delete the school's own roles. The proprietor role itself is fixed.
 */
class RoleController extends Controller
{
    public function __construct(private CurrentSchool $current) {}

    public function index(): View
    {
        $roles = collect(config('figureedu.school_roles'))->except(['parent', 'student'])->merge(SchoolRoles::custom());
        $models = $this->roles()->keyBy('name');

        $holders = User::with(['roles', 'staff.department'])->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $roles->keys()))->orderBy('name')->get()
            ->flatMap(fn ($u) => $u->roles->pluck('name')->map(fn ($r) => [$r, $u]))
            ->groupBy(0)->map(fn ($rows) => $rows->pluck(1));

        return view('roles.index', [
            'roles' => $roles,
            'groups' => RolePermissions::DESCRIPTIONS,
            'map' => $roles->keys()->mapWithKeys(fn ($r) => [$r => array_flip($models[$r]?->permissions->pluck('name')->all() ?? RolePermissions::for($r))]),
            'models' => $models,
            'holders' => $holders,
        ]);
    }

    public function create(): View
    {
        return view('roles.edit', ['role' => null, 'label' => '', 'granted' => [], 'groups' => $this->grantable()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $name = 'custom_'.Str::slug($data['label'], '_');
        if ($this->roles()->contains('name', $name) || array_key_exists($name, config('figureedu.school_roles'))) {
            return back()->withInput()->withErrors(['label' => 'There is already a role with that name.']);
        }
        $role = Role::create(['name' => $name, 'guard_name' => 'web', 'school_id' => $this->current->id()]);
        $role->forceFill(['label' => $data['label'], 'is_custom' => true])->save();
        $this->apply($role, $data['permissions'] ?? []);
        activity()->causedBy($request->user())->event('role_created')->withProperties(['role' => $data['label'], 'permissions' => $data['permissions'] ?? []])->log('Created a role');

        return redirect()->route('roles.index')->with('status', "Role \"{$data['label']}\" created. Give it to staff from their staff page.");
    }

    public function edit(string $role): View
    {
        $model = $this->editable($role);

        return view('roles.edit', ['role' => $model, 'label' => SchoolRoles::label($model->name), 'granted' => $model->permissions->pluck('name')->all(),
            'groups' => $this->grantable(), 'defaults' => $model->is_custom ? null : RolePermissions::for($model->name)]);
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        $model = $this->editable($role);
        $data = $this->validated($request, $model);
        $before = $model->permissions->pluck('name')->sort()->values()->all();
        $model->is_custom ? $model->forceFill(['label' => $data['label']]) : $model->forceFill(['customised' => true]);
        $model->save();
        $this->apply($model, $data['permissions'] ?? []);
        activity()->causedBy($request->user())->event('role_changed')
            ->withProperties(['role' => SchoolRoles::label($model->name), 'before' => $before, 'after' => collect($data['permissions'] ?? [])->sort()->values()->all()])->log('Changed what a role can do');

        return redirect()->route('roles.index')->with('status', SchoolRoles::label($model->name).' saved. It takes effect on their next page.');
    }

    /** Put a built-in role back to FigureEdu's defaults (it then follows future updates again). */
    public function reset(Request $request, string $role): RedirectResponse
    {
        $model = $this->editable($role);
        abort_if($model->is_custom, 404);
        $model->forceFill(['customised' => false])->save();
        $this->apply($model, RolePermissions::for($model->name));
        activity()->causedBy($request->user())->event('role_reset')->withProperties(['role' => $model->name])->log('Reset a role to the default');

        return redirect()->route('roles.index')->with('status', SchoolRoles::label($model->name).' is back to the default.');
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        $model = $this->editable($role);
        abort_unless($model->is_custom, 404);
        if ($model->users()->exists()) {
            return back()->withErrors(['role' => 'Take this role away from everyone who has it before deleting it.']);
        }
        $label = $model->label;
        $model->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SchoolRoles::forget();
        activity()->causedBy($request->user())->event('role_deleted')->withProperties(['role' => $label])->log('Deleted a role');

        return redirect()->route('roles.index')->with('status', "Role \"{$label}\" deleted.");
    }

    private function roles()
    {
        return Role::with('permissions')->where('school_id', $this->current->id())->get();
    }

    private function editable(string $name): Role
    {
        abort_if(in_array($name, SchoolRoles::LOCKED, true), 403, 'This role cannot be changed.');

        return Role::with('permissions')->where(['school_id' => $this->current->id(), 'name' => $name])->firstOrFail();
    }

    /** Permission groups a school may hand out (owner-only ones and the parent portal left out). */
    private function grantable(): array
    {
        return collect(RolePermissions::DESCRIPTIONS)->map(fn ($perms) => collect($perms)->except(array_merge(SchoolRoles::OWNER_ONLY, ['portal.view']))->all())->filter()->all();
    }

    private function validated(Request $request, ?Role $role): array
    {
        $allowed = collect($this->grantable())->flatMap(fn ($p) => array_keys($p))->all();

        return $request->validate([
            'label' => [$role && ! $role->is_custom ? 'nullable' : 'required', 'string', 'min:3', 'max:60'],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in($allowed)],
        ]);
    }

    private function apply(Role $role, array $permissions): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($this->current->id());
        $role->syncPermissions($permissions);
        $registrar->forgetCachedPermissions();
        SchoolRoles::forget();
    }
}
