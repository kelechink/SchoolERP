<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RolePermissions;
use Illuminate\View\View;

/** Every role at the school, what it can do, and who holds it. */
class RoleController extends Controller
{
    public function __invoke(): View
    {
        $roles = collect(config('figureedu.school_roles'))->except(['parent', 'student']);

        $holders = User::with(['roles', 'staff.department'])->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $roles->keys()))->orderBy('name')->get()
            ->flatMap(fn ($u) => $u->roles->pluck('name')->map(fn ($r) => [$r, $u]))
            ->groupBy(0)->map(fn ($rows) => $rows->pluck(1));

        return view('roles.index', [
            'roles' => $roles,
            'groups' => RolePermissions::DESCRIPTIONS,
            'map' => collect($roles->keys())->mapWithKeys(fn ($r) => [$r => array_flip(RolePermissions::for($r))]),
            'holders' => $holders,
        ]);
    }
}
