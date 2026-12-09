<?php

namespace Tests\Feature\Results;

use App\Jobs\GenerateReportCards;
use App\Models\ReportBatch;
use App\Models\ResultComment;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Student;
use App\Models\SubjectResult;
use App\Models\TraitRating;
use App\Services\Results\ReportCardData;
use App\Services\Results\ResultCalculator;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResultWorkflowTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildClass();
        [$ada, $bayo, $chidi] = $this->students;
        $this->enter($this->mathsTeacher, $this->maths, $ada, [18, 17, 55]);     // 90 A1
        $this->enter($this->mathsTeacher, $this->maths, $bayo, [10, 10, 40]);    // 60 C4
        $this->enter($this->mathsTeacher, $this->maths, $chidi, [10, 10, 40]);   // 60 C4
        $this->enter($this->englishTeacher, $this->english, $ada, [10, 10, 30]); // 50 C6
        $this->enter($this->englishTeacher, $this->english, $bayo, [5, 5, 20]);  // 30 F9
        // Chidi has no English scores: left out of his average.
    }

    private function compute(): void
    {
        $this->inSchool($this->school, fn () => app(ResultCalculator::class)->compute($this->term, $this->arm));
    }

    public function test_ranking_shares_positions_on_ties(): void
    {
        $ranks = app(ResultCalculator::class)->rank(collect([1 => 90.0, 2 => 60.0, 3 => 60.0, 4 => 50.0]));
        $this->assertSame([1 => 1, 2 => 2, 3 => 2, 4 => 4], $ranks);
    }

    public function test_totals_grades_and_positions(): void
    {
        $this->compute();
        [$ada, $bayo, $chidi] = $this->students;

        $this->inSchool($this->school, function () use ($ada, $bayo, $chidi) {
            $maths = SubjectResult::where('subject_id', $this->maths->id)->get()->keyBy('student_id');
            $this->assertSame(90.0, (float) $maths[$ada->id]->total);
            $this->assertSame('A', $maths[$ada->id]->grade);
            $this->assertSame(1, $maths[$ada->id]->position);
            $this->assertSame(2, $maths[$bayo->id]->position);
            $this->assertSame(2, $maths[$chidi->id]->position);
            $this->assertSame(70.0, (float) $maths[$ada->id]->class_average);
            $this->assertSame(90.0, (float) $maths[$ada->id]->class_highest);

            $this->assertSame('F', SubjectResult::where(['subject_id' => $this->english->id, 'student_id' => $bayo->id])->value('grade'));

            $summaries = ResultSummary::all()->keyBy('student_id');
            $this->assertSame(70.0, (float) $summaries[$ada->id]->average);  // (90+50)/2
            $this->assertSame(60.0, (float) $summaries[$chidi->id]->average); // maths only
            $this->assertSame(45.0, (float) $summaries[$bayo->id]->average);
            $this->assertSame([1, 2, 3], [$summaries[$ada->id]->position, $summaries[$chidi->id]->position, $summaries[$bayo->id]->position]);
            $this->assertSame(1, $summaries[$chidi->id]->subjects_count);
            $this->assertSame(3, $summaries[$ada->id]->out_of);
        });
    }

    public function test_approve_then_publish(): void
    {
        $this->onSchool($this->school);
        $principal = $this->schoolUser($this->school, 'principal');

        // A proprietor cannot approve; publishing before approval is refused.
        $this->actingAs($this->schoolUser($this->school, 'proprietor'))
            ->post(route('results.approve', $this->arm))->assertForbidden();
        $this->post(route('results.publish', $this->arm))->assertStatus(422);

        $this->actingAs($principal)->get(route('results.broadsheet', $this->arm))->assertOk();
        $this->post(route('results.approve', $this->arm))->assertRedirect();
        $this->assertSame('approved', $this->inSchool($this->school, fn () => ResultPublication::sole()->status));

        $this->post(route('results.publish', $this->arm))->assertRedirect();
        $this->inSchool($this->school, function () {
            $this->assertSame('published', ResultPublication::sole()->status);
            $this->assertSame(0, ResultSummary::whereNull('verify_code')->count());
        });

        // Published results cannot be reopened.
        $this->post(route('results.reopen', $this->arm))->assertStatus(422);
        $this->get(route('results.broadsheet', $this->arm))->assertOk()->assertSee('Ada');
    }

    public function test_only_configured_roles_can_publish(): void
    {
        $this->inSchool($this->school, fn () => $this->school->putSettings(['result_publishers' => ['proprietor']]));
        $this->inSchool($this->school, fn () => ResultPublication::for($this->term, $this->arm)->update(['status' => 'approved']));

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'))
            ->post(route('results.publish', $this->arm))->assertForbidden();
        $this->actingAs($this->schoolUser($this->school, 'proprietor'))
            ->post(route('results.publish', $this->arm))->assertRedirect();
    }

    public function test_teachers_cannot_see_the_broadsheet(): void
    {
        $this->onSchool($this->school)->actingAs($this->mathsTeacher)
            ->get(route('results.broadsheet', $this->arm))->assertForbidden();
    }

    public function test_broadsheet_exports_to_excel(): void
    {
        $this->compute();
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'))
            ->get(route('results.export', $this->arm))->assertOk()->assertDownload();
    }

    public function test_class_teacher_saves_ratings_and_comments(): void
    {
        $this->compute();
        $ada = $this->students[0];
        $this->onSchool($this->school)->actingAs($this->englishTeacher);

        $this->get(route('results.class', $this->arm))->assertOk()->assertSee('Test Ada');
        $this->put(route('results.class.update', $this->arm), ['students' => [
            $ada->id => ['comment' => 'A careful worker.', 'days_present' => 60, 'days_absent' => 2, 'traits' => ['Punctuality' => 5, 'Made up' => 3]],
        ]])->assertRedirect();

        $this->inSchool($this->school, function () use ($ada) {
            $this->assertSame('A careful worker.', ResultComment::where('student_id', $ada->id)->value('class_teacher_comment'));
            $this->assertSame(['Punctuality' => 5], TraitRating::pluck('rating', 'trait')->all());
        });

        // Not the class teacher of this arm.
        $this->actingAs($this->mathsTeacher)->get(route('results.class', $this->arm))->assertForbidden();
    }

    public function test_single_report_card_pdf(): void
    {
        $this->compute();
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));

        $response = $this->get(route('results.report', $this->students[0]))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));

        $this->get(route('results.report', $this->inSchool($this->school, fn () => Student::create(['admission_no' => 'N', 'first_name' => 'No', 'last_name' => 'Result', 'gender' => 'male']))))
            ->assertNotFound();
    }

    public function test_bulk_report_cards_run_on_the_queue(): void
    {
        Storage::fake('local');
        $this->compute();
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));

        Queue::fake();
        $this->post(route('results.bulk', $this->arm))->assertRedirect(route('results.batches'));
        Queue::assertPushed(GenerateReportCards::class);

        $batch = $this->inSchool($this->school, fn () => ReportBatch::sole());
        (new GenerateReportCards($this->school->id, $batch->id))->handle(app(CurrentSchool::class), app(ReportCardData::class));

        $batch = $this->inSchool($this->school, fn () => $batch->fresh());
        $this->assertSame('done', $batch->status);
        $this->assertSame(3, $batch->count);
        Storage::disk('local')->assertExists($batch->path);

        $this->get(route('results.batches'))->assertOk()->assertSee('Download PDF');
        $link = $this->get(route('results.batches.download', $batch))->assertRedirect()->headers->get('Location');
        $this->get($link)->assertOk()->assertDownload();
        $this->get(route('results.batches.file', $batch))->assertForbidden(); // unsigned
    }

    public function test_verify_page_confirms_published_results_only(): void
    {
        $this->compute();
        $code = $this->inSchool($this->school, function () {
            ResultSummary::where('student_id', $this->students[0]->id)->update(['verify_code' => 'ABCDEFGHJK']);

            return 'ABCDEFGHJK';
        });

        $this->onSchool($this->school);
        $this->get(route('results.verify', $code))->assertNotFound()->assertSee('could not find');

        $this->inSchool($this->school, fn () => ResultPublication::for($this->term, $this->arm)->update(['status' => 'published']));
        $this->get(route('results.verify', $code))->assertOk()->assertSee('This result is genuine');

        // Another school's host does not reveal it.
        $this->onSchool($this->createSchool(['slug' => 'other']));
        $this->get(route('results.verify', $code))->assertNotFound()->assertSee('could not find');
    }
}
