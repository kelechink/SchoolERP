<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\AssessmentComponent;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\Score;
use App\Models\Section;
use App\Services\Results\CurriculumProfiles;
use App\Services\StandardStructure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Sections with their grading scale and CA/exam columns; grading scales and bands. */
class SectionController extends Controller
{
    public function index(): View
    {
        return view('setup.sections', [
            'sections' => Section::with(['components', 'gradingScale'])->orderBy('sort')->get(),
            'scales' => GradingScale::with('bands')->orderBy('name')->get(),
            'profiles' => CurriculumProfiles::PROFILES,
            'formulas' => collect(StandardStructure::FORMULAS)->map(fn ($f) => ['label' => $f[0], 'rows' => collect($f[1])->map(fn ($c) => ['name' => $c[0], 'max_score' => $c[1]])->all(), 'exam' => collect($f[1])->search(fn ($c) => $c[2])])->all(),
        ]);
    }

    public function update(Request $request, Section $section): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'grading_scale_id' => ['nullable', Rule::exists('grading_scales', 'id')->where('school_id', $section->school_id)],
            'components' => ['required', 'array', 'min:1', 'max:8'],
            'components.*.name' => ['required', 'string', 'max:30', 'distinct'],
            'components.*.max_score' => ['required', 'integer', 'min:1', 'max:100'],
            'exam_index' => ['nullable', 'integer'],
        ]);

        $total = collect($data['components'])->sum('max_score');

        if ($total !== 100) {
            throw ValidationException::withMessages(['components' => "The CA and exam columns must add up to 100 (they add up to {$total})."]);
        }

        // A column that already holds scores keeps its maximum and cannot be
        // removed: deleting it would delete the scores, and a new maximum
        // would change every recorded total.
        $existing = $section->components()->get()->values();
        foreach ($existing as $i => $component) {
            if (! Score::where('assessment_component_id', $component->id)->exists()) {
                continue;
            }
            $new = $data['components'][$i] ?? null;
            if ($new === null) {
                throw ValidationException::withMessages(['components' => "{$component->name} already has scores, so it cannot be removed. Start the new formula next session, or clear its scores first."]);
            }
            if ((int) $new['max_score'] !== (int) $component->max_score) {
                throw ValidationException::withMessages(['components' => "{$component->name} already has scores out of {$component->max_score}, so its maximum cannot change. Start the new formula next session, or clear its scores first."]);
            }
        }

        DB::transaction(function () use ($section, $data) {
            $section->update(['name' => $data['name'], 'grading_scale_id' => $data['grading_scale_id'] ?? null]);

            // Columns are replaced only while no scores exist for them; once
            // scores are recorded, the results module locks the structure.
            $existing = $section->components()->get()->values();

            foreach (array_values($data['components']) as $i => $c) {
                $attrs = ['name' => $c['name'], 'max_score' => $c['max_score'], 'sort' => $i + 1,
                    'is_exam' => (int) ($data['exam_index'] ?? -1) === $i];

                if ($component = $existing->get($i)) {
                    $component->update($attrs);
                } else {
                    AssessmentComponent::create($attrs + ['section_id' => $section->id]);
                }
            }

            $existing->slice(count($data['components']))->each(fn ($c) => $c->delete());
        });

        return back()->with('status', "{$section->name} saved.");
    }

    /** Apply a ready-made curriculum profile: scale, CA/exam split, report layout. */
    public function profile(Request $request, Section $section): RedirectResponse
    {
        $data = $request->validate(['profile' => ['required', Rule::in(array_keys(CurriculumProfiles::PROFILES))]]);

        return back()->with('status', CurriculumProfiles::apply($section, $data['profile']));
    }

    public function storeScale(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::in(['score', 'percentage', 'descriptive'])],
        ]);

        GradingScale::create($data);

        return back()->with('status', 'Grading scale created. Add its bands below.');
    }

    public function updateScale(Request $request, GradingScale $scale): RedirectResponse
    {
        $data = $request->validate([
            'bands' => ['required', 'array', 'min:1', 'max:15'],
            'bands.*.grade' => ['required', 'string', 'max:10', 'distinct'],
            'bands.*.min_score' => ['required', 'numeric', 'between:0,100'],
            'bands.*.max_score' => ['required', 'numeric', 'between:0,100', 'gte:bands.*.min_score'],
            'bands.*.remark' => ['nullable', 'string', 'max:40'],
            'bands.*.point' => ['nullable', 'numeric', 'between:0,99'],
        ]);

        $bands = collect($data['bands'])->sortBy('min_score')->values();

        // Bands must cover 0–100 without overlaps.
        if ((float) $bands->first()['min_score'] !== 0.0 || (float) $bands->last()['max_score'] !== 100.0) {
            throw ValidationException::withMessages(['bands' => 'Bands must start at 0 and end at 100.']);
        }
        foreach ($bands->slice(1)->values() as $i => $band) {
            $previous = $bands[$i];
            if ((float) $band['min_score'] <= (float) $previous['max_score']
                || (float) $band['min_score'] - (float) $previous['max_score'] > 1) {
                throw ValidationException::withMessages(['bands' => "Band {$band['grade']} overlaps or leaves a gap after {$previous['grade']}."]);
            }
        }

        DB::transaction(function () use ($scale, $bands) {
            $scale->bands()->delete();
            foreach ($bands as $band) {
                GradeBand::create($band + ['grading_scale_id' => $scale->id]);
            }
        });

        return back()->with('status', "{$scale->name} saved.");
    }
}
