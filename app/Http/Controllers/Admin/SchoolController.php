<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SchoolRequest;
use App\Models\School;
use App\Models\WhatsAppAccount;
use App\Services\ModuleCatalogue;
use App\Services\SchoolProvisioner;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SchoolController extends Controller
{
    public function index(Request $request): View
    {
        $schools = School::query()
            ->withCount('users')
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q
                ->where('name', 'like', "%{$term}%")->orWhere('slug', 'like', "%{$term}%"))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.schools.index', ['schools' => $schools]);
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
        $school->load(['domains', 'modules']);

        return view('admin.schools.show', [
            'school' => $school,
            'userCount' => $school->users()->count(),
            'whatsapp' => WhatsAppAccount::withoutGlobalScope(SchoolScope::class)->where('school_id', $school->id)->first(),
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
        $school->update($request->schoolAttributes());
        $provisioner->syncModules($school, $request->validated('modules', []));

        activity()->performedOn($school)->causedBy($request->user())
            ->withProperties(['modules' => $request->validated('modules', [])])
            ->event('modules_updated')
            ->log('School modules updated');

        return redirect()->route('admin.schools.show', $school)->with('status', 'School updated.');
    }
}
