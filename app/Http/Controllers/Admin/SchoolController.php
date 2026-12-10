<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SchoolRequest;
use App\Models\School;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Services\Campus\CampusGroups;
use App\Services\ModuleCatalogue;
use App\Services\Platform\PlatformBilling;
use App\Services\Platform\SchoolHealth;
use App\Services\SchoolProvisioner;
use App\Services\Security\SupportAccess;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolController extends Controller
{
    public function index(Request $request, PlatformBilling $billing, SchoolHealth $health): View
    {
        $schools = School::query()
            ->withCount('users')
            ->with(['accountManager', 'contracts', 'modules'])
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q
                ->where('name', 'like', "%{$term}%")->orWhere('slug', 'like', "%{$term}%"))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $rows = $schools->getCollection()->mapWithKeys(fn (School $s) => [$s->id => [
            'students' => $billing->activeStudents($s),
            'health' => $health->score($health->for($s)),
            'renews_on' => $s->contracts->whereNotNull('renews_on')->sortBy('renews_on')->first()?->renews_on,
            'addons' => $s->modules->where('enabled', true)->filter(fn ($m) => config('figureedu.modules.'.$m->module.'.plan') === 'addon')->map(fn ($m) => config('figureedu.modules.'.$m->module.'.name'))->values()->all(),
        ]]);

        return view('admin.schools.index', ['schools' => $schools, 'rows' => $rows]);
    }

    public function create(): View
    {
        return view('admin.schools.create', ['school' => new School([
            'plan' => 'plus',
            'primary_colour' => '#1e3a8a',
            'secondary_colour' => '#f59e0b',
            'setup_fee_status' => 'unpaid',
        ])]);
    }

    public function store(SchoolRequest $request, SchoolProvisioner $provisioner): RedirectResponse
    {
        $school = $provisioner->provision($request->schoolAttributes(), [
            'name' => $request->validated('proprietor_name'),
            'email' => $request->validated('proprietor_email'),
            'phone' => $request->validated('proprietor_phone'),
        ]);

        return redirect()->route('admin.schools.show', $school)
            ->with('status', "School created. An invite has been sent to {$request->validated('proprietor_email')}.");
    }

    public function show(School $school): View
    {
        $school->load(['domains', 'modules', 'accountManager', 'contracts' => fn ($q) => $q->with('uploader')->latest('signed_on')]);

        return view('admin.schools.show', [
            'school' => $school,
            'userCount' => $school->users()->count(),
            'whatsapp' => WhatsAppAccount::withoutGlobalScope(SchoolScope::class)->where('school_id', $school->id)->first(),
            'supportOn' => app(SupportAccess::class)->allowed($school),
            'supportUsers' => app(SupportAccess::class)->candidates($school),
        ]);
    }

    public function edit(School $school): View
    {
        $school->load('modules');

        return view('admin.schools.edit', [
            'school' => $school,
            'planModules' => ModuleCatalogue::forPlan($school->plan),
        ]);
    }

    public function update(SchoolRequest $request, School $school, SchoolProvisioner $provisioner): RedirectResponse
    {
        $school->update(['school_group_id' => $request->groupId()] + $request->schoolAttributes());
        $provisioner->syncModules($school, $request->validated('modules', []));

        activity()->performedOn($school)->causedBy($request->user())
            ->withProperties(['modules' => $request->validated('modules', [])])
            ->event('modules_updated')
            ->log('School modules updated');

        return redirect()->route('admin.schools.show', $school)->with('status', 'School updated.');
    }

    /** Give this school's proprietor one login across every campus of its group. */
    public function linkOwner(School $school, CampusGroups $groups, CurrentSchool $current): RedirectResponse
    {
        abort_if($school->school_group_id === null, 422, 'Put the school in a group first.');
        $owner = $current->run($school, fn () => User::role('proprietor')->where('is_active', true)->orderBy('id')->first());
        abort_if($owner === null, 422, 'This school has no active proprietor.');
        $count = $groups->linkOwner($owner);

        return redirect()->route('admin.schools.show', $school)->with('status', "{$owner->name} can now switch between {$school->group->name} campuses ({$count} linked).");
    }
}
