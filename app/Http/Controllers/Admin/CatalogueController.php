<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\ModuleCatalogue;
use App\Services\Platform\Catalogue;
use App\Services\SchoolProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Plans and add-ons: prices, which modules each plan includes, discounts and allowances. */
class CatalogueController extends Controller
{
    public function edit(): View
    {
        return view('admin.catalogue.edit', [
            'catalogue' => Catalogue::current(),
            'moduleNames' => collect(config('figureedu.modules'))->map(fn ($m) => $m['name'])->all(),
            'tiers' => [...config('figureedu.plan_order'), 'addon'],
            'schoolCounts' => School::selectRaw('plan, count(*) as n')->groupBy('plan')->pluck('n', 'plan'),
        ]);
    }

    public function update(Request $request, SchoolProvisioner $provisioner): RedirectResponse
    {
        $plans = array_keys(config('figureedu.plans'));
        $tiers = [...config('figureedu.plan_order'), 'addon'];
        $data = $request->validate([
            'plans' => ['required', 'array'],
            'plans.*.name' => ['required', 'string', 'max:40'],
            'plans.*.price_naira' => ['required', 'numeric', 'min:0', 'max:100000'],
            'modules' => ['required', 'array'],
            'modules.*' => ['required', Rule::in($tiers)],
            'founding_discount_percent' => ['required', 'integer', 'between:0,100'],
            'bus_per_term_naira' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'allowances' => ['required', 'array'],
            'allowances.*.*' => ['required', 'integer', 'min:0', 'max:1000'],
            'unit_costs.sms' => ['required', 'numeric', 'min:0', 'max:1000'],
            'unit_costs.whatsapp' => ['required', 'numeric', 'min:0', 'max:1000'],
            'unit_costs.ai_per_1k_tokens' => ['required', 'numeric', 'min:0', 'max:1000'],
            'apply_modules' => ['nullable', 'boolean'],
        ]);
        // The core modules every school needs cannot move to an add-on.
        foreach (['setup', 'students', 'staff', 'results', 'fees'] as $core) {
            abort_if(($data['modules'][$core] ?? null) === 'addon', 422, 'Core modules cannot be add-ons.');
        }

        $before = Catalogue::current();
        $catalogue = [
            'plans' => collect($plans)->mapWithKeys(fn ($p) => [$p => ['name' => $data['plans'][$p]['name'], 'price_per_student_kobo' => (int) round($data['plans'][$p]['price_naira'] * 100)]])->all(),
            'modules' => collect(config('figureedu.modules'))->keys()->mapWithKeys(fn ($m) => [$m => $data['modules'][$m] ?? config("figureedu.modules.$m.plan")])->all(),
            'founding_discount_percent' => (int) $data['founding_discount_percent'],
            'bus_per_term_kobo' => (int) round($data['bus_per_term_naira'] * 100),
            'usage' => [
                'allowances' => collect($plans)->mapWithKeys(fn ($p) => [$p => collect(['sms', 'whatsapp', 'ai'])->mapWithKeys(fn ($k) => [$k => (int) ($data['allowances'][$p][$k] ?? 0)])->all()])->all(),
                'unit_costs_kobo' => collect($data['unit_costs'])->map(fn ($v) => (int) round($v * 100))->all(),
            ],
        ];
        Catalogue::save($catalogue, $request->user()->id);

        activity()->event('catalogue')->withProperties(['before' => $before, 'after' => Catalogue::current()])->log('Plans catalogue changed');

        $message = 'Catalogue saved. New prices apply from the next invoice run.';
        if ($request->boolean('apply_modules')) {
            $count = 0;
            School::all()->each(function (School $school) use ($provisioner, &$count) {
                // Keep any add-ons the school already has; reset plan modules to the catalogue.
                $addons = $school->modules()->where('enabled', true)->pluck('module')
                    ->filter(fn ($m) => config("figureedu.modules.$m.plan") === 'addon')->all();
                $provisioner->syncModules($school, [...ModuleCatalogue::forPlan($school->plan), ...$addons]);
                $count++;
            });
            $message .= " Modules updated for {$count} ".str('school')->plural($count).'.';
        }

        return back()->with('status', $message);
    }
}
