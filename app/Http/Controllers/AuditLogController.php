<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $current): View
    {
        abort_unless($request->user()->can('audit.view'), 403);

        $entries = Activity::forSchool($current->id())
            ->with('causer')
            ->latest('id')
            ->paginate(50);

        return view('audit.index', ['entries' => $entries]);
    }
}
