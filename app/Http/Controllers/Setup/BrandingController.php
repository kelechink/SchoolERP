<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Support\Brand;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Logo, colours and the school's rules (positions, publishing, fee clearance). */
class BrandingController extends Controller
{
    public function edit(CurrentSchool $current): View
    {
        return view('setup.branding', ['school' => $current->get()]);
    }

    public function update(Request $request, CurrentSchool $current): RedirectResponse
    {
        $school = $current->get();
        abort_unless($request->user()->can('school.settings') || $request->user()->can('setup.manage'), 403);

        $data = $request->validate([
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
            'primary_colour' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_colour' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:150'],
            'admission_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z0-9\/-]+$/'],
            'positions_enabled' => ['boolean'],
            'result_publishers' => ['required', 'array', 'min:1'],
            'result_publishers.*' => [Rule::in(['principal', 'proprietor'])],
            'fee_clearance_rule' => ['required', Rule::in(['full', 'partial', 'none'])],
            'nav_position' => ['nullable', Rule::in(array_keys(Brand::NAV_POSITIONS))],
        ]);

        // School rules are proprietor-only.
        $rulesAllowed = $request->user()->can('school.settings');

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->storeAs(
                'schools/'.$school->id.'/branding',
                'logo-'.Str::random(12).'.'.$request->file('logo')->extension(),
                'local',
            );
            $school->logo_path = $path;
        }

        $school->fill([
            'primary_colour' => $data['primary_colour'],
            'secondary_colour' => $data['secondary_colour'],
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
        ]);

        // Where the menu sits is part of the look, so whoever sets branding can change it.
        if (! empty($data['nav_position'])) {
            $school->settings = array_replace($school->settings ?? [], ['nav_position' => $data['nav_position']]);
        }

        if ($rulesAllowed) {
            $school->settings = array_replace($school->settings ?? [], [
                'admission_prefix' => $data['admission_prefix'] ?? null,
                'positions_enabled' => $request->boolean('positions_enabled'),
                'result_publishers' => array_values($data['result_publishers']),
                'fee_clearance_rule' => $data['fee_clearance_rule'],
            ]);
        }

        $school->save();

        return back()->with('status', $rulesAllowed ? 'Branding and rules saved.' : 'Branding saved. Only the proprietor can change school rules.');
    }
}
