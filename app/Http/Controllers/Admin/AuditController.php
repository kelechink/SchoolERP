<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Platform audit log: every change made from the back office, by whom and when. */
class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $admins = User::where('is_platform_admin', true)->whereNull('school_id')->pluck('id');

        $entries = Activity::with(['causer'])
            ->where('causer_type', (new User)->getMorphClass())->whereIn('causer_id', $admins)
            ->when($request->filled('q'), fn ($q) => $q->where('description', 'like', '%'.$request->string('q').'%'))
            ->latest('id')->paginate(50)->withQueryString();

        return view('admin.audit.index', ['entries' => $entries, 'schools' => School::pluck('name', 'id')]);
    }
}
