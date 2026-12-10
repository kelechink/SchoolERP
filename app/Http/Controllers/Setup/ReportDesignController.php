<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\ResultComment;
use App\Models\ResultSummary;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use App\Models\TraitRating;
use App\Services\Results\CurriculumProfiles;
use App\Services\Results\ReportDesign;
use App\Support\Qr;
use App\Support\SchoolTraits;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The report card designer: pick a template, then fields, order, logo
 * placement, colour and signatures, with a live preview built from sample
 * data. No developer needed for a new layout.
 */
class ReportDesignController extends Controller
{
    public function edit(Section $section): View
    {
        $section->load('gradingScale');

        return view('setup.report-design', [
            'section' => $section,
            'design' => ReportDesign::for($section)->values,
            'presets' => ReportDesign::PRESETS,
            'blocks' => ReportDesign::BLOCKS,
            'columns' => ReportDesign::COLUMNS,
            'logos' => ReportDesign::LOGO_POSITIONS,
            'observes' => CurriculumProfiles::observes($section),
        ]);
    }

    public function update(Request $request, Section $section): RedirectResponse
    {
        $input = $this->validated($request);
        $current = ReportDesign::for($section)->values;

        // Keep each signature's saved image unless a new one is uploaded or it is removed.
        foreach ($input['signatures'] as $i => &$sig) {
            $sig['image'] = $current['signatures'][$i]['image'] ?? null;
            if ($request->boolean("signatures.$i.remove_image")) {
                $sig['image'] = null;
            }
            if ($file = $request->file("signatures.$i.file")) {
                $sig['image'] = $file->storeAs('schools/'.$section->school_id.'/signatures', $section->ulid.'-'.$i.'-'.Str::random(8).'.'.$file->extension(), 'local');
            }
        }
        unset($sig);

        $design = ReportDesign::normalise($input);
        // Delete images no longer used, so old signatures do not linger.
        collect($current['signatures'])->pluck('image')->filter()
            ->diff(collect($design['signatures'])->pluck('image')->filter())
            ->each(fn ($path) => Storage::disk('local')->delete($path));

        $section->update(['report_design' => $design, 'report_template' => $design['preset']]);
        activity()->performedOn($section)->event('updated')->log('Report card design changed for '.$section->name);

        return back()->with('status', "Report card design saved for {$section->name}.");
    }

    /** The preview pane: HTML for the live view, or the real PDF on request. */
    public function preview(Request $request, Section $section, CurrentSchool $current): Response
    {
        $design = new ReportDesign(ReportDesign::normalise($this->validated($request)));
        // Saved signature images still show in the preview.
        $saved = ReportDesign::for($section)->values['signatures'];
        $design->values['signatures'] = collect($design->signatures)->map(fn ($s, $i) => ['image' => $request->boolean("signatures.$i.remove_image") ? null : ($saved[$i]['image'] ?? null)] + $s)->all();

        $card = $this->sample($section, $design, $current);

        if ($request->input('format') === 'pdf') {
            return Pdf::loadView('pdf.report-cards', ['cards' => [$card]])->setPaper('a4')->stream('sample-report.pdf');
        }

        return response()->view('pdf.report-cards', ['cards' => [$card], 'preview' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'preset' => ['required', Rule::in(array_keys(ReportDesign::PRESETS))],
            'style' => ['nullable', Rule::in(['classic', 'modern', 'compact'])],
            'title' => ['nullable', 'string', 'max:60'],
            'accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', Rule::in(array_keys(ReportDesign::LOGO_POSITIONS))],
            'photo' => ['nullable', 'boolean'],
            'year_summary' => ['nullable', 'boolean'],
            'blocks' => ['array'],
            'blocks.*' => [Rule::in(array_keys(ReportDesign::BLOCKS))],
            'columns' => ['array'],
            'columns.*' => [Rule::in(array_keys(ReportDesign::COLUMNS))],
            'signatures' => ['array', 'max:3'],
            'signatures.*.role' => ['nullable', 'string', 'max:40'],
            'signatures.*.name' => ['nullable', 'string', 'max:60'],
            'signatures.*.file' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:512'],
            'footer' => ['nullable', 'string', 'max:200'],
        ]) + ['blocks' => [], 'columns' => [], 'signatures' => []];
    }

    /** A believable sample card for the preview: real school, components and scale; made-up child. */
    private function sample(Section $section, ReportDesign $design, CurrentSchool $current): array
    {
        $school = $current->get();
        $section->load(['components', 'gradingScale.bands']);
        $observes = CurriculumProfiles::observes($section);
        $components = $section->components;
        $term = Term::current() ?? (new Term)->forceFill(['name' => 'First term']);
        $term->setRelation('academicSession', $term->academicSession ?? (new AcademicSession)->forceFill(['name' => now()->year.'/'.(now()->year + 1)]));

        $arm = (new ClassArm)->forceFill(['name' => 'A']);
        $arm->setRelation('schoolClass', $section->classes()->first() ?? (new SchoolClass)->forceFill(['name' => $section->name.' 1']));
        $student = (new Student)->forceFill(['first_name' => 'Chiamaka', 'last_name' => 'Okafor', 'admission_no' => 'SAMPLE/001', 'gender' => 'female']);

        $subjects = collect(['English Studies' => [17, 16, 52], 'Mathematics' => [19, 18, 55], 'Basic Science' => [14, 15, 44], 'Social Studies' => [16, 12, 41], 'Cultural and Creative Arts' => [18, 19, 50], 'Computer Studies' => [15, 17, 48]]);
        $rows = $subjects->map(function ($marks, $name) use ($components, $section) {
            $values = $components->values()->map(fn ($c, $i) => min($c->max_score, round(($marks[min($i, 2)] / ($i === 2 ? 60 : 20)) * $c->max_score)))->all();
            $total = array_sum($values);
            $grade = $section->gradingScale?->gradeFor($total);

            return ['name' => $name, 'components' => $values, 'total' => $total, 'grade' => $grade['grade'] ?? '—', 'remark' => $grade['remark'] ?? '', 'position' => rand(1, 12),
                'class_average' => max(30, $total - 9.5), 'class_highest' => min(100, $total + 8), 'class_lowest' => max(10, $total - 31)];
        })->values()->all();

        $levels = $section->gradingScale?->bands->sortByDesc('min_score')->values();
        $notes = ['Counts confidently to 20 and recognises numerals.', 'Retells a familiar story in order.', 'Shares and takes turns during play.', 'Holds a pencil correctly; forming letters well.', 'Curious about plants and living things.'];
        $observations = $observes ? collect(['Mathematics', 'Literacy', 'Personal, social and emotional', 'Physical development', 'Understanding the world'])
            ->map(fn ($area, $i) => ['subject' => $area, 'descriptor' => $levels?->get($i % max(1, $levels->count()))?->grade, 'note' => $notes[$i]])->all() : [];

        $traits = collect([
            ...collect(['Punctuality' => 5, 'Neatness' => 4, 'Politeness' => 5, 'Teamwork' => 4])->map(fn ($r, $t) => new TraitRating(['domain' => 'affective', 'trait' => $t, 'rating' => $r]))->values(),
            ...collect(['Handwriting' => 4, 'Sports' => 3, 'Crafts' => 5])->map(fn ($r, $t) => new TraitRating(['domain' => 'psychomotor', 'trait' => $t, 'rating' => $r]))->values(),
        ])->groupBy('domain');

        $summary = (new ResultSummary)->forceFill(['average' => 66.4, 'position' => 3, 'out_of' => 28, 'subjects_count' => count($rows), 'verify_code' => 'SAMPLE12']);

        return [
            'design' => $design,
            'observes' => $observes,
            'observations' => $observations,
            'scaleBands' => $observes ? $section->gradingScale->bands->map(fn ($b) => ['grade' => $b->grade, 'remark' => $b->remark])->all() : [],
            'signatureImages' => collect($design->signatures)->map(fn ($s) => $this->dataUri($s['image'] ?? null))->all(),
            'school' => $school,
            'student' => $student,
            'term' => $term,
            'arm' => $arm,
            'components' => $components,
            'subjects' => $rows,
            'summary' => $summary,
            'comment' => (new ResultComment)->forceFill(['class_teacher_comment' => 'A focused and cheerful learner who has made steady progress this term.', 'principal_comment' => 'Well done. Keep it up next term.', 'days_present' => 58, 'days_absent' => 2]),
            'traits' => $traits,
            'traitScale' => SchoolTraits::scale($school),
            'traitHeadings' => SchoolTraits::headings($school),
            'positionsEnabled' => (bool) $school->setting('positions_enabled'),
            'balanceKobo' => 0,
            'verifyUrl' => null,
            'qr' => Qr::dataUri('https://'.$school->platformHost().'/verify/SAMPLE12'),
            'logo' => $this->dataUri($school->logo_path),
            'photo' => null,
        ];
    }

    private function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:'.Storage::disk('local')->mimeType($path).';base64,'.base64_encode(Storage::disk('local')->get($path));
    }
}
