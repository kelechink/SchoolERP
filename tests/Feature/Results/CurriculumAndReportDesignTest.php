<?php

namespace Tests\Feature\Results;

use App\Models\Observation;
use App\Models\ResultSummary;
use App\Models\Section;
use App\Services\Results\CurriculumProfiles;
use App\Services\Results\ReportCardData;
use App\Services\Results\ReportDesign;
use App\Services\Results\ResultCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CurriculumAndReportDesignTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildClass();
    }

    private function section(): Section
    {
        return $this->inSchool($this->school, fn () => $this->arm->schoolClass->section->fresh());
    }

    public function test_designer_saves_layout_and_previews_it(): void
    {
        Storage::fake('local');
        $section = $this->section();
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'));

        $this->get(route('setup.report-design', $section))->assertOk()->assertSee('Live preview');

        $design = [
            'preset' => 'modern', 'style' => 'modern', 'title' => 'Terminal report', 'accent' => '#7C3AED', 'logo' => 'center', 'photo' => '0',
            'blocks' => ['scores', 'info', 'signatures'], 'columns' => ['components', 'remark'],
            'signatures' => [['role' => 'Principal', 'name' => 'Mrs Okonkwo', 'file' => UploadedFile::fake()->image('sig.png', 200, 60)], ['role' => '']],
            'footer' => 'Knowledge and service',
        ];

        // The preview shows the layout without saving it.
        $html = $this->post(route('setup.report-design.preview', $section), $design)->assertOk()->getContent();
        $this->assertStringContainsString('Terminal report', $html);
        $this->assertStringContainsString('Knowledge and service', $html);
        $this->assertStringContainsString('#7c3aed', $html);
        $this->assertStringNotContainsString('Outstanding fees', $html);
        $this->assertStringNotContainsString('Psychomotor', $html);
        $this->assertLessThan(strpos($html, 'Admission no.'), strpos($html, 'Class avg.') ?: strpos($html, '>Total<'));
        $this->assertNull($section->fresh()->report_design);

        $this->post(route('setup.report-design.preview', $section), $design + ['format' => 'pdf'])
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->put(route('setup.report-design.update', $section), $design)->assertRedirect();
        $saved = $section->fresh()->report_design;
        $this->assertSame(['scores', 'info', 'signatures'], $saved['blocks']);
        $this->assertSame('#7c3aed', $saved['accent']);
        $this->assertFalse($saved['photo']);
        $this->assertCount(1, $saved['signatures']); // the blank role is dropped
        Storage::disk('local')->assertExists($saved['signatures'][0]['image']);

        // Removing the image deletes the file.
        $old = $saved['signatures'][0]['image'];
        $this->put(route('setup.report-design.update', $section), ['signatures' => [['role' => 'Principal', 'remove_image' => '1']]] + $design)->assertRedirect();
        $this->assertNull($section->fresh()->report_design['signatures'][0]['image']);
        Storage::disk('local')->assertMissing($old);

        // Real report cards use the saved design.
        $this->enter($this->mathsTeacher, $this->maths, $this->students[0], [18, 17, 55]);
        $this->inSchool($this->school, function () {
            app(ResultCalculator::class)->compute($this->term, $this->arm);
            $card = app(ReportCardData::class)->build($this->students[0], $this->term, false);
            $this->assertSame('Terminal report', $card['design']->title);
            $this->assertFalse($card['design']->shows('traits'));
        });
        $this->get(route('results.report', $this->students[0]))->assertOk();

        // Teachers cannot change the design.
        $this->actingAs($this->mathsTeacher)->get(route('setup.report-design', $section))->assertForbidden();
    }

    public function test_profiles_set_scale_formula_and_layout(): void
    {
        $this->inSchool($this->school, function () {
            $section = $this->arm->schoolClass->section->fresh();
            CurriculumProfiles::apply($section, 'british');
            $section->refresh()->load('components', 'gradingScale');

            $this->assertSame('british', $section->curriculum);
            $this->assertSame('IGCSE (A*–U)', $section->gradingScale->name);
            $this->assertSame([15, 15, 70], $section->components->pluck('max_score')->all());
            $this->assertSame('modern', ReportDesign::for($section)->preset);
            $this->assertSame('A*', $section->gradingScale->gradeFor(93)['grade']);

            $pct = CurriculumProfiles::scale('percentage');
            $this->assertSame('87.5%', $pct->gradeFor(87.5)['grade']);
            $this->assertSame('B · Very good', $pct->gradeFor(87.5)['remark']);
        });

        // Once scores exist the columns are kept; only the scale and layout change.
        $this->columns = $this->inSchool($this->school, fn () => $this->section()->components()->get()->values()->all());
        $this->enter($this->mathsTeacher, $this->maths, $this->students[0], [10, 10, 50]);
        $message = $this->inSchool($this->school, fn () => CurriculumProfiles::apply($this->section(), 'nigerian_senior'));
        $this->assertStringContainsString('already hold scores', $message);
        $this->inSchool($this->school, fn () => $this->assertSame([15, 15, 70], $this->section()->components()->pluck('max_score')->all()));

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'))
            ->post(route('setup.sections.profile', $this->section()), ['profile' => 'american'])->assertRedirect();
        $this->inSchool($this->school, fn () => $this->assertSame('Percentage', $this->section()->gradingScale->name));
    }

    public function test_early_years_record_observations_instead_of_scores(): void
    {
        $this->inSchool($this->school, fn () => CurriculumProfiles::apply($this->section(), 'early_years'));
        [$ada, $bayo] = $this->students;

        $this->onSchool($this->school)->actingAs($this->mathsTeacher);
        $this->get(route('results.home'))->assertOk()->assertSee('children observed')->assertSee(route('results.observations', [$this->arm, $this->maths]), false);
        $this->get(route('results.observations', [$this->arm, $this->maths]))->assertOk()->assertSee('Emerging')->assertSee('Exceeding');

        $this->post(route('results.observations.save', [$this->arm, $this->maths]), ['rows' => [
            $ada->ulid => ['descriptor' => 'Exceeding', 'note' => 'Counts to 50 and explains her thinking.'],
            $bayo->ulid => ['descriptor' => 'Grade A', 'note' => ''],
        ]])->assertSessionHasErrors('rows.'.$bayo->ulid.'.descriptor');

        $this->post(route('results.observations.save', [$this->arm, $this->maths]), ['rows' => [
            $ada->ulid => ['descriptor' => 'Exceeding', 'note' => 'Counts to 50 and explains her thinking.'],
            $bayo->ulid => ['descriptor' => 'Emerging', 'note' => ''],
        ]])->assertRedirect()->assertSessionHas('status');

        // Only the assigned teacher can record for the subject.
        $this->actingAs($this->englishTeacher)->get(route('results.observations', [$this->arm, $this->maths]))->assertForbidden();

        $this->inSchool($this->school, function () use ($ada) {
            $this->assertSame(2, Observation::count());
            app(ResultCalculator::class)->compute($this->term, $this->arm->fresh());
            $summary = ResultSummary::where('student_id', $ada->id)->first();
            $this->assertSame(1, $summary->subjects_count);
            $this->assertNull($summary->position);

            $card = app(ReportCardData::class)->build($ada, $this->term, false);
            $this->assertTrue($card['observes']);
            $this->assertSame('Exceeding', $card['observations'][0]['descriptor']);
            $html = view('pdf.report-cards', ['cards' => [$card]])->render();
            $this->assertStringContainsString('Counts to 50', $html);
            $this->assertStringContainsString('Area of learning', $html);
        });

        $this->actingAs($this->schoolUser($this->school, 'principal'))->get(route('results.report', $ada))->assertOk();
    }

    public function test_score_sections_have_no_observation_screen(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher)
            ->get(route('results.observations', [$this->arm, $this->maths]))->assertNotFound();
    }

    public function test_national_ca_export_maps_classes_by_code(): void
    {
        $this->enter($this->mathsTeacher, $this->maths, $this->students[0], [18, 17, 55]);
        $this->inSchool($this->school, function () {
            $this->arm->schoolClass->update(['name' => 'Year 7', 'national_code' => 'JSS1']);
            app(ResultCalculator::class)->compute($this->term, $this->arm);
        });

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));
        $this->get(route('results.national-ca'))->assertOk()->assertSee('Year 7')->assertSee('JSS1');

        $csv = $this->get(route('results.national-ca.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('National class code', $csv);
        $this->assertMatchesRegularExpression('/JSS1,"Year 7",A,A0,Test,Ada,F,Mathematics,[^,]*,35,55,90,/', $csv);

        $this->actingAs($this->mathsTeacher)->get(route('results.national-ca'))->assertForbidden();
    }
}
