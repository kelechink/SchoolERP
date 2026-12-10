<?php

namespace App\Support;

use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;

/**
 * A school's roles: the built-in ones from config plus any it created.
 * Custom role names are "custom_<slug>"; their label is shown everywhere a
 * role name is.
 */
class SchoolRoles
{
    /** Built-in staff roles (parent and student are never given from the staff page). */
    public const BUILT_IN_STAFF = ['proprietor', 'principal', 'bursar', 'finance_manager', 'accountant', 'cashier', 'admin_officer', 'class_teacher', 'subject_teacher', 'storekeeper'];

    /** Roles whose permissions cannot be changed: the owner (so nobody is locked out) and the portal roles. */
    public const LOCKED = ['proprietor', 'parent', 'student'];

    /** Permissions only the proprietor role holds. */
    public const OWNER_ONLY = ['roles.manage', 'data.export', 'school.settings'];

    private static array $custom = [];

    /** @return array<string, string> name => label, for the current school */
    public static function custom(): array
    {
        $school = app(CurrentSchool::class)->id();
        if (! $school) {
            return [];
        }

        return self::$custom[spl_object_id(app()).':'.$school] ??= DB::table('roles')->where(['school_id' => $school, 'is_custom' => true])->orderBy('label')->pluck('label', 'name')->all();
    }

    public static function forget(): void
    {
        self::$custom = [];
    }

    public static function label(string $name): string
    {
        return config('figureedu.school_roles.'.$name) ?? self::custom()[$name] ?? $name;
    }

    /** @return array<string, string> roles that can be given to staff, built-in first */
    public static function staffOptions(): array
    {
        return collect(self::BUILT_IN_STAFF)->mapWithKeys(fn ($r) => [$r => config('figureedu.school_roles.'.$r)])->all() + self::custom();
    }

    /** @return list<string> */
    public static function staffNames(): array
    {
        return array_keys(self::staffOptions());
    }
}
