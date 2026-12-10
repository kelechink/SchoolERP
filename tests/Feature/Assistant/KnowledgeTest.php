<?php

namespace Tests\Feature\Assistant;

use App\Models\KnowledgeDocument;
use App\Models\KnowledgeItem;
use App\Models\UnansweredQuestion;
use App\Services\Assistant\KnowledgeBase;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Assistant\SchoolAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class KnowledgeTest extends TestCase
{
    use AssistantFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildAssistantSchool();
    }

    private function item(array $attrs): KnowledgeItem
    {
        $item = KnowledgeItem::create($attrs + ['category' => 'other', 'status' => 'published']);
        app(KnowledgeBase::class)->indexItem($item);

        return $item;
    }

    public function test_only_published_unexpired_items_are_used(): void
    {
        $this->inSchool($this->school, function () {
            $this->item(['title' => 'Inter-house sports circular', 'body' => 'Inter-house sports holds on Friday at the stadium.', 'expires_on' => today()->subDay()]);
            $this->item(['title' => 'Uniform list (draft)', 'body' => 'Uniform: green checked shirt.', 'status' => 'draft']);
            $this->item(['title' => 'Bank details', 'body' => 'Pay into Zenith Bank account 1234567890, Greenfield Academy.', 'category' => 'bank']);

            $kb = app(KnowledgeBase::class);
            $this->assertCount(0, $kb->search('When is the inter-house sports?'));
            $this->assertCount(0, $kb->search('uniform shirt'));
            $this->assertSame('Bank details', $kb->search('What is the school bank account?')->first()['title']);

            // The expired circular is not used in an answer either.
            $this->useModel(new OfflineModel);
            $reply = app(SchoolAssistant::class)->handle($this->conversationFor($this->obi, 'portal'), 'When is the inter-house sports?', 'portal');
            $this->assertStringNotContainsString('stadium', $reply->body);
            $this->assertStringContainsString('passed your question', $reply->body);
        });
    }

    public function test_an_unanswered_question_appears_on_the_admins_weekly_list_and_becomes_an_answer(): void
    {
        $this->useModel(new OfflineModel);
        $this->inSchool($this->school, fn () => app(SchoolAssistant::class)->handle($this->conversationFor($this->obi, 'portal'), 'Do you offer French lessons?', 'portal'));

        $principal = $this->schoolUser($this->school, 'principal');
        $this->onSchool($this->school)->actingAs($principal);
        $gap = $this->inSchool($this->school, fn () => UnansweredQuestion::sole());
        $this->get(route('assistant.knowledge'))->assertOk()->assertSee('Do you offer French lessons?');

        $this->post(route('assistant.knowledge.store'), ['category' => 'faq', 'title' => 'French lessons', 'body' => 'Yes, French is taught from JSS 1 twice a week.',
            'status' => 'published', 'gap_id' => $gap->id])->assertRedirect();
        $this->inSchool($this->school, function () use ($gap) {
            $this->assertSame('answered', $gap->fresh()->status);
            $this->assertSame('gap', KnowledgeItem::where('title', 'French lessons')->value('source'));
            $this->assertStringContainsString('twice a week', app(KnowledgeBase::class)->search('french lessons')->first()['text']);
        });
        $this->get(route('assistant.knowledge'))->assertDontSee('Do you offer French lessons?');
    }

    public function test_documents_are_split_into_passages_and_used_once_published(): void
    {
        $principal = $this->schoolUser($this->school, 'principal');
        $this->onSchool($this->school)->actingAs($principal);
        $text = "School handbook\n\n".str_repeat('General rules apply to every student at all times. ', 30)."\n\nPhones: students may not bring mobile phones to school. Phones found are kept until the end of term.";
        $this->post(route('assistant.documents.store'), ['title' => 'Handbook', 'file' => UploadedFile::fake()->createWithContent('handbook.txt', $text)])
            ->assertSessionHas('status');

        $this->inSchool($this->school, function () {
            $doc = KnowledgeDocument::sole();
            $this->assertGreaterThan(1, $doc->chunk_count);
            $this->assertCount(0, app(KnowledgeBase::class)->search('mobile phones'), 'drafts are not used');
        });
        $doc = $this->inSchool($this->school, fn () => KnowledgeDocument::sole());
        $this->post(route('assistant.documents.publish', $doc), ['status' => 'published']);
        $this->inSchool($this->school, fn () => $this->assertStringContainsString('mobile phones', app(KnowledgeBase::class)->search('Can my child bring phones?')->first()['text']));
    }

    public function test_system_items_are_filled_in_from_the_school(): void
    {
        $this->inSchool($this->school, function () {
            app(KnowledgeBase::class)->syncSystemItems();
            $dates = KnowledgeItem::where('system_key', 'term_dates')->sole();
            $this->assertSame(['published', 'system'], [$dates->status, $dates->source]);
            $this->assertNotEmpty(app(KnowledgeBase::class)->search('term dates'));
        });

        // Staff cannot edit them; they stay in step with the system.
        $principal = $this->schoolUser($this->school, 'principal');
        $item = $this->inSchool($this->school, fn () => KnowledgeItem::where('system_key', 'term_dates')->sole());
        $this->onSchool($this->school)->actingAs($principal)
            ->put(route('assistant.knowledge.update', $item), ['category' => 'calendar', 'title' => 'x', 'body' => 'y', 'status' => 'published'])->assertForbidden();
    }

    public function test_knowledge_and_settings_need_the_manage_permission(): void
    {
        $bursar = $this->schoolUser($this->school, 'bursar');
        $this->onSchool($this->school)->actingAs($bursar);
        $this->get(route('assistant.inbox'))->assertOk();
        $this->get(route('assistant.knowledge'))->assertForbidden();
        $this->get(route('assistant.settings'))->assertForbidden();

        $teacher = $this->schoolUser($this->school, 'subject_teacher');
        $this->actingAs($teacher)->get(route('assistant.inbox'))->assertForbidden();
    }
}
