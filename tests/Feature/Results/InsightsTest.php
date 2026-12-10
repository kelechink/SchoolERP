<?php

namespace Tests\Feature\Results;

use App\Models\AttendanceRecord;
use App\Models\InsightReport;
use App\Models\ResultComment;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelTurn;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Insights\WeeklyInsights;
use App\Services\Results\ResultCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildClass();
        $this->school->modules()->updateOrCreate(['module' => 'ai_insights'], ['enabled' => true]);
        $this->app->instance(AssistantModel::class, new OfflineModel);

        [$ada, $bayo, $chidi] = $this->students;
        // Ada is doing well; Bayo is failing and often absent; Chidi is average.
        $this->enter($this->mathsTeacher, $this->maths, $ada, [18, 18, 55]);
        $this->enter($this->mathsTeacher, $this->maths, $bayo, [5, 6, 20]);
        $this->enter($this->mathsTeacher, $this->maths, $chidi, [8, 8, 25]);
        $this->enter($this->englishTeacher, $this->english, $ada, [15, 15, 45]);
        $this->enter($this->englishTeacher, $this->english, $bayo, [6, 5, 15]);
        $this->enter($this->englishTeacher, $this->english, $chidi, [12, 12, 35]);

        $this->inSchool($this->school, function () use ($bayo, $ada) {
            $monday = CarbonImmutable::now(config('figureedu.timezone'))->startOfWeek();
            foreach (range(0, 9) as $i) {
                $day = $monday->subDays($i)->toDateString();
                AttendanceRecord::create(['student_id' => $bayo->id, 'class_arm_id' => $this->arm->id, 'term_id' => $this->term->id, 'date' => $day, 'status' => $i % 2 ? 'absent' : 'present']);
                AttendanceRecord::create(['student_id' => $ada->id, 'class_arm_id' => $this->arm->id, 'term_id' => $this->term->id, 'date' => $day, 'status' => 'present']);
            }
        });
    }

    public function test_weekly_insight_finds_students_at_risk_and_weak_subjects(): void
    {
        $report = $this->inSchool($this->school, fn () => app(WeeklyInsights::class)->run());
        $d = $report->data;

        $this->assertSame(1, $d['at_risk_total']);
        $this->assertSame('Test Bayo', $d['at_risk'][0]['name']);
        $this->assertContains('attendance 50%', $d['at_risk'][0]['reasons']);
        $this->assertSame(28.5, $d['at_risk'][0]['average']); // (31 + 26) / 2

        // Maths averages (91 + 31 + 41) / 3 = 54.3; English (75 + 26 + 59) / 3 = 53.3: neither under 50.
        $this->assertSame([], $d['weak_subjects']);
        $this->assertSame('English Studies', $d['subjects'][0]['subject']);

        // No model: a rule-based summary that names the student.
        $this->assertSame('rules', $report->written_by);
        $this->assertStringContainsString('Test Bayo', $report->summary);

        // Running again in the same week updates the same report.
        $this->inSchool($this->school, fn () => app(WeeklyInsights::class)->run());
        $this->inSchool($this->school, fn () => $this->assertSame(1, InsightReport::count()));
    }

    public function test_ai_writes_the_briefing_from_the_figures(): void
    {
        $model = new InsightModel('Pupil 1 in JSS 1 A needs support: CA 31% and attendance 50%.');
        $this->app->instance(AssistantModel::class, $model);

        $report = $this->inSchool($this->school, fn () => app(WeeklyInsights::class)->run());

        $this->assertSame('fake', $report->written_by);
        $this->assertStringStartsWith('Test Bayo in JSS 1 A', $report->summary, 'the placeholder is swapped back for the real name');
        $this->assertStringNotContainsString('Bayo', $model->material, 'children\'s names never go to the AI provider');
        $this->assertStringContainsString('"name": "Pupil 1"', $model->material);
        $this->assertStringContainsString('"students_at_risk": 1', $model->material);
        $this->assertStringContainsString('attendance 50%', $model->material);
    }

    public function test_insights_page_and_access(): void
    {
        $principal = $this->schoolUser($this->school, 'principal');
        $this->onSchool($this->school)->actingAs($principal);

        $this->get(route('insights.index'))->assertOk()->assertSee('No insights yet');
        $this->post(route('insights.refresh'))->assertRedirect(route('insights.index'));
        $this->get(route('insights.index'))->assertOk()->assertSee('Students at risk')->assertSee('Test Bayo')->assertSee('attendance 50%');
        $this->get(route('dashboard'))->assertOk()->assertSee('Students at risk');

        $this->actingAs($this->mathsTeacher)->get(route('insights.index'))->assertForbidden();

        $this->school->modules()->where('module', 'ai_insights')->update(['enabled' => false]);
        $this->actingAs($principal)->get(route('insights.index'))->assertNotFound();
    }

    public function test_ai_drafts_comments_for_teacher_approval(): void
    {
        [$ada, $bayo, $chidi] = $this->students;
        $this->inSchool($this->school, fn () => app(ResultCalculator::class)->compute($this->term, $this->arm));
        $this->app->instance(AssistantModel::class, $model = new InsightModel("Sure:\n".json_encode([
            $ada->ulid => 'Pupil 1 has had an excellent term, especially in Mathematics.',
            $bayo->ulid => 'Pupil 2 works hard in class; more reading in English will help.',
            'someone-else' => 'Should be ignored.',
        ])));

        // The class teacher drafts; nothing counts until saved.
        $this->onSchool($this->school)->actingAs($this->englishTeacher);
        $this->post(route('results.class.draft', $this->arm))->assertRedirect()->assertSessionHas('status');
        $this->assertStringNotContainsString('Ada', $model->material);
        $this->assertStringContainsString('"first_name": "Pupil 1"', $model->material);

        $this->inSchool($this->school, function () use ($ada, $chidi) {
            $comment = ResultComment::where('student_id', $ada->id)->first();
            $this->assertSame('Ada has had an excellent term, especially in Mathematics.', $comment->class_teacher_draft);
            $this->assertNull($comment->class_teacher_comment);
            // Chidi was missing from the model's answer: a rule-based draft fills the gap.
            $this->assertStringContainsString('Strongest in English Studies', ResultComment::where('student_id', $chidi->id)->value('class_teacher_draft'));
        });

        $this->get(route('results.class', $this->arm))->assertOk()->assertSee('AI draft')->assertSee('especially in Mathematics');

        $this->put(route('results.class.update', $this->arm), ['students' => [
            $ada->id => ['comment' => 'Ada has had an excellent term. Well done!'],
        ]])->assertRedirect();
        $this->inSchool($this->school, function () use ($ada) {
            $comment = ResultComment::where('student_id', $ada->id)->first();
            $this->assertSame('Ada has had an excellent term. Well done!', $comment->class_teacher_comment);
            $this->assertNull($comment->class_teacher_draft);
            $this->assertSame($this->englishTeacher->id, $comment->class_teacher_user_id);
        });

        // Another teacher cannot draft for this class.
        $this->actingAs($this->mathsTeacher)->post(route('results.class.draft', $this->arm))->assertForbidden();

        // The principal drafts and approves the principal's comments on the broadsheet.
        $principal = $this->schoolUser($this->school, 'principal');
        $this->actingAs($principal)->post(route('results.comments.draft', $this->arm))->assertRedirect();
        $this->get(route('results.broadsheet', $this->arm))->assertOk()->assertSee('Amber boxes are AI drafts');
        $this->put(route('results.comments', $this->arm), ['comments' => [$bayo->id => 'See me with your parents.']])->assertRedirect();
        $this->inSchool($this->school, function () use ($bayo) {
            $comment = ResultComment::where('student_id', $bayo->id)->first();
            $this->assertSame('See me with your parents.', $comment->principal_comment);
            $this->assertNull($comment->principal_draft);
        });
    }
}

class InsightModel implements AssistantModel
{
    public string $material = '';

    public function __construct(private string $reply) {}

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        throw new \LogicException('not used');
    }

    public function write(string $instructions, string $material): ?string
    {
        $this->material = $material;

        return $this->reply;
    }

    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        return $this->write($instructions, $material);
    }

    public function name(): string
    {
        return 'fake';
    }
}
