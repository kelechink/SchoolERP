<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\Platform\SchoolHealth;
use Illuminate\View\View;

class HealthController extends Controller
{
    public function index(SchoolHealth $health): View
    {
        $rows = School::orderBy('name')->get()->map(fn (School $s) => $health->for($s));

        return view('admin.health.index', ['rows' => $rows, 'roles' => SchoolHealth::ROLES]);
    }
}
