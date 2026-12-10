<?php

namespace Tests\Feature\Cbt;

use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Guardian;
use App\Models\LessonNote;
use App\Models\Message;
use App\Models\Staff;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelTurn;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Cbt\WeeklyPractice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Results\ResultsFixture;
use Tests\TestCase;

class WeeklyPracticeTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    private PracticeModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildClass();
        $this->school->modules()->updateOrCreate(['module' => 'cbt'], ['enabled' => true]);
        $this->model = new PracticeModel;
        $this->app->instance(AssistantModel::class, $this->model);
    }

    private function note(string $topic = 'Fractions', ?string $week = null, string $status = 'approved'): LessonNote
    {
        return $this->inSchool($this->school, fn () => LessonNote::create([
            'staff_id' => Staff::where('user_id', $this->mathsTeacher->id)->value('id'),
            'school_class_id' => $this->arm->school_class_id, 'subject_id' => $this->maths->id,
            'week_starting' => $week ?? CarbonImmutable::now(config('figureedu.timezone'))->startOfWeek()->toDateString(),
            'topic' => $topic, 'objectives' => 'Add and subtract fractions', 'content' => 'Common denominators. 1/2 + 1/4 = 3/4.',
            'status' => $status,
        ]));
    }

    public function test_ai_drafts_from_the_lesson_note_teacher_publishes_student_practises_and_parent_gets_report(): void
    {
        $note = $this->note();
        $this->inSchool($this->school, fn () => Staff::where('user_id', $this->mathsTeacher->id)->update(['phone' => '+2348039998888']));
        $this->onSchool($this->school)->actingAs($this->englishTeacher)->post(route('cbt.practice.from-note', $note))->assertForbidden();

        $this->actingAs($this->mathsTeacher)->post(route('cbt.practice.from-note', $note))->assertRedirect();
        $test = $this->inSchool($this->school, fn () => CbtTest::practice()->firstOrFail());

        // The model was given the lesson itself and asked to research; malformed items were dropped.
        $this->assertStringContainsString('Common denominators', $this->model->material);
        $this->assertTrue($this->model->researched);
        $this->assertSame('draft', $test->status);
        $this->assertCount(10, $test->question_ids);
        $this->assertSame("https://nerdc.gov.ng/fractions\nhttps://example.edu/fractions", $test->sources);
        $first = $this->inSchool($this->school, fn () => CbtQuestion::find($test->question_ids[0]));
        $this->assertSame('ai', $first->source);
        $this->assertNotEmpty($first->explanation);

        // The teacher was told, and sees the draft with explanations.
        $this->assertTrue($this->inSchool($this->school, fn () => Message::where('kind', 'practice')->exists()));
        $this->get(route('cbt.show', $test))->assertOk()->assertSee('Publish to students')->assertSee('Why:')->assertSee('nerdc.gov.ng');

        $this->post(route('cbt.practice.act', $test), ['action' => 'remove', 'question' => $test->question_ids[9]])->assertSessionHas('status');
        $this->assertCount(9, $test->fresh()->question_ids);
        $this->post(route('cbt.practice.act', $test), ['action' => 'publish'])->assertSessionHas('status');
        $this->assertSame('published', $test->fresh()->status);

        // The student signs in with their own practice PIN, not a test PIN.
        $ada = $this->students[0];
        $pin = $this->inSchool($this->school, fn () => $ada->fresh()->practicePin());
        $this->assertSame(8, strlen($pin));
        $this->post(route('cbt.sit.sign-in'), ['admission_no' => $ada->admission_no, 'pin' => $pin])->assertRedirect(route('cbt.sit.practice'));
        $this->get(route('cbt.sit.practice'))->assertOk()->assertSee('Mathematics: Fractions')->assertSee('Start');

        $attempt = $this->inSchool($this->school, fn () => CbtAttempt::where(['student_id' => $ada->id, 'cbt_test_id' => $test->id])->firstOrFail());
        $otherAttempt = $this->inSchool($this->school, fn () => CbtAttempt::where('student_id', $this->students[1]->id)->firstOrFail());
        $this->post(route('cbt.sit.practice.open', $otherAttempt))->assertNotFound();

        $this->post(route('cbt.sit.practice.open', $attempt))->assertRedirect(route('cbt.sit.exam'));
        $this->post(route('cbt.sit.start'));
        $attempt->refresh();
        foreach ($attempt->question_order as $i => $qid) {
            $q = $this->inSchool($this->school, fn () => CbtQuestion::find($qid));
            // Right on the first six, wrong on the rest.
            $want = $i < 6 ? $q->answer : ($q->answer + 1) % 4;
            $this->postJson(route('cbt.sit.answer'), ['question' => $qid, 'choice' => array_search($want, $attempt->option_orders[$qid], true)])->assertOk();
        }
        $this->post(route('cbt.sit.submit'))->assertRedirect(route('cbt.sit.done'));
        $this->get(route('cbt.sit.done'))->assertOk()->assertSee('6 / 9')->assertSee('Go through the answers')->assertSee('Why:')->assertSee('Back to my practice');
        $this->post(route('cbt.sit.sign-out'), ['back' => 1])->assertRedirect(route('cbt.sit.practice'));
        $this->get(route('cbt.sit.practice'))->assertSee('6/9')->assertSee('Review');

        // Monday: the parent gets the week's practice summary.
        $this->inSchool($this->school, function () use ($ada) {
            $g = Guardian::create(['name' => 'Mrs Test', 'phone' => '+2348031111111']);
            $ada->attachGuardian($g, 'mother', true);
            $sent = app(WeeklyPractice::class)->reportWeek(CarbonImmutable::now(config('figureedu.timezone'))->startOfWeek());
            $this->assertSame(1, $sent);
            $body = Message::where('kind', 'practice_report')->value('body');
            $this->assertStringContainsString('Mathematics (Fractions): 6/9', $body);
            $this->assertStringContainsString($ada->fresh()->practice_pin, $body);
        });
    }

    public function test_weekly_run_covers_this_weeks_approved_notes_and_brings_back_missed_questions(): void
    {
        $tz = config('figureedu.timezone');
        $thisWeek = CarbonImmutable::now($tz)->startOfWeek();
        $lastWeek = $this->note('Whole numbers', $thisWeek->subWeek()->toDateString());
        $this->note('Draft note', null, 'submitted');
        $this->note('Fractions');

        $this->inSchool($this->school, function () use ($lastWeek, $thisWeek) {
            $practice = app(WeeklyPractice::class);
            $old = $practice->forNote($lastWeek);
            $practice->publish($old);
            // Everyone got the first question wrong last week.
            $missed = $old->question_ids[0];
            $key = CbtQuestion::find($missed)->answer;
            foreach ($old->attempts as $a) {
                $a->update(['started_at' => now(), 'submitted_at' => now(), 'question_order' => [$missed], 'answers' => [$missed => ($key + 1) % 4],
                    'correct' => 0, 'total' => 1, 'percent' => 0]);
            }

            $this->school->putSettings(['practice' => ['enabled' => true, 'questions' => 5, 'research' => false, 'auto_publish' => true, 'duration_minutes' => 15]]);
            $result = $practice->runWeek($thisWeek);
            $this->assertSame(['made' => 1, 'errors' => []], $result);

            $new = CbtTest::practice()->where('title', 'Practice: Fractions')->firstOrFail();
            $this->assertSame('published', $new->status); // auto-publish
            $this->assertSame(15, $new->duration_minutes);
            $this->assertContains($missed, $new->question_ids); // revision
            $this->assertCount(6, $new->question_ids);           // 5 new + 1 revision
            $this->assertFalse($this->model->researched);        // research switched off
            $this->assertSame(3, $new->attempts()->count());

            // Running again does nothing new.
            $this->assertSame(0, $practice->runWeek($thisWeek)['made']);
        });

        $this->artisan('figureedu:practice', ['--school' => $this->school->slug])->assertSuccessful();
    }

    public function test_without_an_ai_key_the_teacher_is_told_plainly(): void
    {
        $this->app->instance(AssistantModel::class, new OfflineModel);
        $note = $this->note();
        $this->onSchool($this->school)->actingAs($this->mathsTeacher)->from(route('cbt.index'))
            ->post(route('cbt.practice.from-note', $note))->assertRedirect(route('cbt.index'))
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'not set up'));
        $this->assertSame(0, $this->inSchool($this->school, fn () => CbtTest::count()));
        $this->get(route('cbt.index'))->assertOk()->assertSee('Draft practice now')->assertSee('Fractions');
    }
}

/** Returns eleven questions: ten good ones and one with only three options, which must be dropped. */
class PracticeModel implements AssistantModel
{
    public string $material = '';

    public bool $researched = false;

    private function reply(): string
    {
        $qs = [];
        for ($i = 1; $i <= 10; $i++) {
            $qs[] = ['question' => "What is {$i}/2 + {$i}/4?", 'options' => [($i * 3).'/4', ($i * 2).'/6', ($i).'/8', ($i * 5).'/4'],
                'answer' => 0, 'explanation' => 'Change halves to quarters, then add.', 'difficulty' => ['easy', 'medium', 'hard'][$i % 3]];
        }
        $qs[] = ['question' => 'Broken', 'options' => ['a', 'b', 'c'], 'answer' => 0];

        return "Here you go:\n".json_encode(['questions' => $qs, 'sources' => ['https://nerdc.gov.ng/fractions', 'https://example.edu/fractions', 'not a url']]);
    }

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        throw new \LogicException('not used');
    }

    public function write(string $instructions, string $material): ?string
    {
        $this->material = $material;
        $this->researched = false;

        return $this->reply();
    }

    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        $this->material = $material;
        $this->researched = true;

        return $this->reply();
    }

    public function name(): string
    {
        return 'practice-fake';
    }
}
