<?php

namespace Tests\Feature\Cbt;

use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest as Test;
use App\Models\Score;
use App\Services\Cbt\CbtEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Results\ResultsFixture;
use Tests\TestCase;

class CbtTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    private string $pair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildClass();
        $this->school->modules()->updateOrCreate(['module' => 'cbt'], ['enabled' => true]);
        $this->pair = $this->arm->school_class_id.'|'.$this->maths->id;
    }

    private function bank(): string
    {
        return "1. What is 3 × 4?\nA. 7\nB. 12 *\nC. 34\n\n2) Which is prime?\nA) 9\nB) 15\nC) 17*\nD) 21\n\n3. Half of 10?\nA. 5 *\nB. 2\n\n4. No answer marked\nA. x\nB. y";
    }

    public function test_parse_reads_pasted_questions(): void
    {
        $r = app(CbtEngine::class)->parse($this->bank());
        $this->assertCount(3, $r['questions']);
        $this->assertSame(['9', '15', '17', '21'], $r['questions'][1]['options']);
        $this->assertSame(2, $r['questions'][1]['answer']);
        $this->assertStringContainsString('mark the correct option', $r['errors'][0]);
    }

    public function test_a_teacher_sets_a_test_students_sit_it_and_scores_go_to_ca(): void
    {
        $this->onSchool($this->school)->actingAs($this->englishTeacher)->get(route('cbt.questions', $this->pair))->assertForbidden();
        $this->actingAs($this->mathsTeacher)->get(route('cbt.index'))->assertOk()->assertSee('JSS 1 · Mathematics');
        $this->post(route('cbt.questions.store', $this->pair), ['text' => $this->bank()])->assertSessionHasErrors('text')->assertSessionHas('status', '3 question(s) added.');
        $ids = $this->inSchool($this->school, fn () => CbtQuestion::pluck('id')->all());
        $ca1 = $this->columns[0];
        $this->post(route('cbt.store', $this->pair), [
            'title' => 'CA1 Maths', 'arm_ids' => [$this->arm->id], 'question_ids' => $ids, 'question_count' => 3, 'duration_minutes' => 10,
            'opens_at' => now('Africa/Lagos')->subMinute()->format('Y-m-d\TH:i'), 'closes_at' => now('Africa/Lagos')->addHours(2)->format('Y-m-d\TH:i'),
            'shuffle' => '1', 'show_score' => '1', 'assessment_component_id' => $ca1->id,
        ])->assertRedirect();
        $test = $this->inSchool($this->school, fn () => Test::sole());
        $this->post(route('cbt.act', $test), ['action' => 'publish'])->assertSessionHas('status', fn ($m) => str_contains($m, '3 PIN(s)'));
        $this->get(route('cbt.slips', $test))->assertOk()->assertHeader('content-type', 'application/pdf');

        [$ada, $bayo] = $this->students;
        $attempt = $this->inSchool($this->school, fn () => CbtAttempt::where('student_id', $ada->id)->sole());
        auth()->logout();

        // Student signs in with admission number + PIN, starts, answers (shuffled positions map back), submits.
        $this->post(route('cbt.sit.sign-in'), ['admission_no' => $ada->admission_no, 'pin' => '000000'])->assertSessionHasErrors('pin');
        $this->post(route('cbt.sit.sign-in'), ['admission_no' => $ada->admission_no, 'pin' => $attempt->pin])->assertRedirect(route('cbt.sit.exam'));
        $this->get(route('cbt.sit.exam'))->assertOk()->assertSee('Start the test');
        $this->post(route('cbt.sit.start'))->assertRedirect();
        $this->get(route('cbt.sit.exam'))->assertOk()->assertSee('CA1 Maths');
        $attempt = $attempt->fresh();
        $questions = $this->inSchool($this->school, fn () => CbtQuestion::whereIn('id', $attempt->question_order)->get()->keyBy('id'));
        foreach ($attempt->question_order as $n => $qid) {
            // Right on the first two, wrong on the last.
            $want = $n < 2 ? $questions[$qid]->answer : ($questions[$qid]->answer + 1) % count($questions[$qid]->options);
            $shown = array_search($want, $attempt->option_orders[$qid], true);
            $this->postJson(route('cbt.sit.answer'), ['question' => $qid, 'choice' => $shown])->assertOk();
        }
        $this->postJson(route('cbt.sit.answer'), ['question' => 999999, 'choice' => 0])->assertStatus(409);
        $this->post(route('cbt.sit.submit'))->assertRedirect(route('cbt.sit.done'));
        $this->get(route('cbt.sit.done'))->assertSee('2 / 3');
        $this->postJson(route('cbt.sit.answer'), ['question' => $attempt->question_order[0], 'choice' => 0])->assertStatus(409);
        $this->post(route('cbt.sit.sign-in'), ['admission_no' => $ada->admission_no, 'pin' => $attempt->pin])->assertSessionHasErrors('pin'); // already submitted

        // Bayo starts but runs out of time: the server submits for him.
        $bayoAttempt = $this->inSchool($this->school, fn () => CbtAttempt::where('student_id', $bayo->id)->sole());
        $this->post(route('cbt.sit.sign-in'), ['admission_no' => $bayo->admission_no, 'pin' => $bayoAttempt->pin]);
        $this->post(route('cbt.sit.start'));
        $this->travel(11)->minutes();
        $this->postJson(route('cbt.sit.answer'), ['question' => $bayoAttempt->fresh()->question_order[0], 'choice' => 0])->assertStatus(409);
        $this->assertNotNull($bayoAttempt->fresh()->submitted_at);
        $this->assertSame(0, (int) $bayoAttempt->fresh()->correct);

        // Results, item analysis and CA: 2/3 of a CA column out of its max.
        $this->actingAs($this->mathsTeacher)->get(route('cbt.show', $test))->assertOk()->assertSee('2/3 (66.7%)')->assertSee('% right');
        $this->post(route('cbt.act', $test), ['action' => 'send'])->assertSessionHas('status', '2 score(s) sent to '.$ca1->name.'.');
        $score = $this->inSchool($this->school, fn () => Score::where(['student_id' => $ada->id, 'assessment_component_id' => $ca1->id])->sole());
        $this->assertEqualsWithDelta(round(66.7 / 100 * $ca1->max_score, 1), (float) $score->value, 0.001);
    }

    public function test_finalise_command_submits_abandoned_attempts(): void
    {
        $this->inSchool($this->school, function () {
            $q = CbtQuestion::create(['subject_id' => $this->maths->id, 'school_class_id' => $this->arm->school_class_id, 'body' => 'Q', 'options' => ['a', 'b'], 'answer' => 0]);
            $test = Test::create(['term_id' => $this->term->id, 'subject_id' => $this->maths->id, 'school_class_id' => $this->arm->school_class_id, 'arm_ids' => [$this->arm->id],
                'title' => 'T', 'duration_minutes' => 5, 'opens_at' => now()->subHour(), 'closes_at' => now()->addHour(), 'question_ids' => [$q->id], 'question_count' => 1]);
            app(CbtEngine::class)->publish($test);
            app(CbtEngine::class)->start($test->attempts()->first());
        });
        $this->travel(6)->minutes();
        $this->artisan('figureedu:cbt-finalise')->assertSuccessful();
        $this->assertSame(1, $this->inSchool($this->school, fn () => CbtAttempt::whereNotNull('submitted_at')->count()));
    }
}
