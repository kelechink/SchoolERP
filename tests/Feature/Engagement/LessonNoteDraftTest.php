<?php

namespace Tests\Feature\Engagement;

use App\Models\LessonNote;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelTurn;
use App\Services\Assistant\Llm\OfflineModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Results\ResultsFixture;
use Tests\TestCase;

class LessonNoteDraftTest extends TestCase
{
    use RefreshDatabase, ResultsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildClass();
        $this->school->modules()->updateOrCreate(['module' => 'ai_insights'], ['enabled' => true]);
    }

    private function form(array $overrides = []): array
    {
        return array_replace(['pair' => $this->arm->school_class_id.'|'.$this->maths->id, 'week_starting' => today()->toDateString(),
            'topic' => 'Fractions', 'objectives' => 'Add simple fractions', 'content' => 'old text'], $overrides);
    }

    public function test_the_teacher_gets_a_draft_back_in_the_form_and_nothing_is_saved_until_they_submit(): void
    {
        $this->app->instance(AssistantModel::class, $model = new DraftModel("## Topic: Fractions\n**Behavioural objectives:** By the end of the lesson, pupils should be able to add halves."));
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->get(route('lesson-notes.index'))->assertOk()->assertSee('Draft with AI');
        $this->from(route('lesson-notes.index'))->post(route('lesson-notes.draft'), $this->form())
            ->assertRedirect(route('lesson-notes.index'))->assertSessionHas('status');

        $this->assertStringContainsString('Subject: Mathematics', $model->material);
        $this->assertStringContainsString('Topic: Fractions', $model->material);
        $this->assertStringContainsString('Add simple fractions', $model->material);
        $this->get(route('lesson-notes.index'))->assertSee('Behavioural objectives: By the end of the lesson', false)->assertDontSee('**', false);
        $this->assertSame(0, $this->inSchool($this->school, fn () => LessonNote::count()));
    }

    public function test_only_own_subjects_a_topic_is_needed_and_no_key_explains_itself(): void
    {
        $this->app->instance(AssistantModel::class, new OfflineModel);
        $this->onSchool($this->school)->actingAs($this->mathsTeacher);

        $this->post(route('lesson-notes.draft'), $this->form(['pair' => $this->arm->school_class_id.'|'.$this->english->id]))->assertForbidden();
        $this->post(route('lesson-notes.draft'), $this->form(['topic' => '']))->assertSessionHasErrors('topic');
        $this->post(route('lesson-notes.draft'), $this->form())->assertSessionHasErrors(['content' => 'The AI is not set up on this server (no API key), so lesson notes cannot be drafted.']);

        // Without AI insights on the plan, the button is hidden and the route closed.
        $this->school->modules()->where('module', 'ai_insights')->update(['enabled' => false]);
        $this->get(route('lesson-notes.index'))->assertOk()->assertDontSee('Draft with AI');
        $this->post(route('lesson-notes.draft'), $this->form())->assertNotFound();
    }
}

class DraftModel implements AssistantModel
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
