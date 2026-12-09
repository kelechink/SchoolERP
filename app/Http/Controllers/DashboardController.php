<?php

namespace App\Http\Controllers;

use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $current): View
    {
        return view('dashboard', [
            'school' => $current->get(),
            'roles' => $request->user()->getRoleNames(),
        ]);
    }
}
