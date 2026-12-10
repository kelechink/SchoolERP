<?php

namespace App\Services;

use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Onboarding step 1-2: Figuraid creates a school; the system enables the
 * plan's modules, creates the default roles and the proprietor login, and
 * sends the proprietor an invite (a password-set link on the school's host).
 */
class SchoolProvisioner
{
    public function __construct(private CurrentSchool $current) {}

    /**
     * @param  array<string, mixed>  $attributes  school attributes
     * @param  array{name: string, email: string, phone?: ?string}  $proprietor
     */
    public function provision(array $attributes, array $proprietor, bool $sendInvite = true): School
    {
        $school = DB::transaction(function () use ($attributes, $proprietor) {
            $school = School::create($attributes);

            $this->syncModules($school, ModuleCatalogue::forPlan($school->plan));

            $this->current->run($school, function (School $school) use ($proprietor) {
                $this->createDefaultRoles($school);
                Department::createDefaults();

                $user = User::create([
                    'name' => $proprietor['name'],
                    'email' => strtolower($proprietor['email']),
                    'phone' => $proprietor['phone'] ?? null,
                    'password' => Str::password(32),
                ]);
                $user->assignRole('proprietor');
            });

            return $school;
        });

        if ($sendInvite) {
            $this->current->run($school, fn () => Password::broker()->sendResetLink([
                'email' => strtolower($proprietor['email']),
            ]));
        }

        return $school;
    }

    /** @param  list<string>  $modules */
    public function syncModules(School $school, array $modules): void
    {
        $known = array_keys(config('figureedu.modules'));

        foreach ($known as $module) {
            $school->modules()->updateOrCreate(
                ['module' => $module],
                ['enabled' => in_array($module, $modules, true)],
            );
        }

        $school->unsetRelation('modules');
    }

    public function createDefaultRoles(School $school): void
    {
        self::ensurePermissions();

        $registrar = app(PermissionRegistrar::class);
        $previousTeam = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($school->id);

        foreach (config('figureedu.school_roles') as $name => $label) {
            $role = Role::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
                'school_id' => $school->id,
            ]);
            if (! $role->customised) { // a school's own changes are kept
                $role->syncPermissions(RolePermissions::for($name));
            }
        }

        $registrar->setPermissionsTeamId($previousTeam);
        $registrar->forgetCachedPermissions();
    }

    public static function ensurePermissions(): void
    {
        foreach (RolePermissions::all() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }
}
