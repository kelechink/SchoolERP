<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\FallbackModel;
use App\Services\Assistant\Llm\GeminiModel;
use App\Services\Assistant\Llm\ModelChain;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Assistant\Llm\OpenAiCompatibleModel;
use App\Services\Assistant\Llm\Pseudonyms;
use App\Services\Assistant\SchoolAssistant;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProvidersTest extends TestCase
{
    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/models/*';

    private const GROK = 'https://api.x.ai/v1/chat/completions';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.gemini.key' => 'g-key', 'services.grok.key' => 'x-key', 'services.anthropic.key' => null,
            'services.ai.order' => ['gemini', 'grok', 'claude'],
        ]);
        Cache::flush();
    }

    private function tools(): array
    {
        return [['name' => 'get_balance', 'description' => 'Fees owed', 'inputSchema' => ['type' => 'object', 'properties' => ['student_ref' => ['type' => 'string']], 'required' => ['student_ref'], 'additionalProperties' => false]]];
    }

    public function test_gemini_tool_use_round_trip_in_the_assistant_message_shape(): void
    {
        Http::fake([self::GEMINI => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'get_balance', 'args' => ['student_ref' => 'S1']]]]], 'finishReason' => 'STOP']], 'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 5]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Ada owes ₦20,000.']]], 'finishReason' => 'STOP']]]),
        ]);
        $model = new GeminiModel(config('services.gemini'));
        $messages = [['role' => 'user', 'content' => 'How much do I owe?']];

        $turn = $model->turn("Rules\n\n---\n\nFacts", $messages, $this->tools());
        $this->assertTrue($turn->wantsTools());
        $this->assertSame(['student_ref' => 'S1'], $turn->toolUses[0]['input']);
        $this->assertSame(['input' => 50, 'output' => 5], $turn->usage);

        $messages[] = ['role' => 'assistant', 'content' => $turn->content];
        $messages[] = ['role' => 'user', 'content' => [['type' => 'tool_result', 'toolUseID' => $turn->toolUses[0]['id'], 'content' => '{"balance":"₦20,000"}', 'isError' => false]]];
        $final = $model->turn('Rules', $messages, $this->tools());
        $this->assertSame('Ada owes ₦20,000.', $final->text);
        $this->assertSame('end_turn', $final->stopReason);

        Http::assertSent(function (Request $r) {
            $body = $r->data();
            $last = end($body['contents']);

            return $r->hasHeader('x-goog-api-key', 'g-key')
                && str_contains($r->url(), 'gemini-flash-latest:generateContent')
                && ! isset($body['tools'][0]['functionDeclarations'][0]['parameters']['additionalProperties'])
                && ($last['parts'][0]['functionResponse']['name'] ?? null) === 'get_balance'
                && $body['safetySettings'][0]['threshold'] === 'BLOCK_LOW_AND_ABOVE';
        });
    }

    public function test_gemini_safety_block_is_a_refusal_and_research_uses_google_search(): void
    {
        Http::fake([self::GEMINI => Http::sequence()
            ->push(['candidates' => [['finishReason' => 'SAFETY']]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Checked answer']]], 'finishReason' => 'STOP']]]),
        ]);
        $model = new GeminiModel(config('services.gemini'));
        $this->assertNull($model->write('x', 'y'));
        $this->assertSame('Checked answer', $model->research('x', 'y'));
        Http::assertSent(fn (Request $r) => isset($r->data()['tools'][0]['google_search']));
    }

    public function test_grok_speaks_the_openai_format_with_tools(): void
    {
        Http::fake([self::GROK => Http::sequence()
            ->push(['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'get_balance', 'arguments' => '{"student_ref":"S1"}']]]], 'finish_reason' => 'tool_calls']], 'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 9]])
            ->push(['choices' => [['message' => ['content' => 'You owe ₦20,000.'], 'finish_reason' => 'stop']]]),
        ]);
        $model = new OpenAiCompatibleModel(config('services.grok'));
        $messages = [['role' => 'user', 'content' => 'Balance?']];
        $turn = $model->turn('Rules', $messages, $this->tools());
        $this->assertSame('call_1', $turn->toolUses[0]['id']);

        $messages[] = ['role' => 'assistant', 'content' => $turn->content];
        $messages[] = ['role' => 'user', 'content' => [['type' => 'tool_result', 'toolUseID' => 'call_1', 'content' => '{"balance":1}', 'isError' => false]]];
        $this->assertSame('You owe ₦20,000.', $model->turn('Rules', $messages, $this->tools())->text);

        [$r] = Http::recorded()[1];
        $this->assertTrue((function (Request $r) {
            $m = $r->data()['messages'];

            return $r->hasHeader('Authorization', 'Bearer x-key') && $r->data()['model'] === 'grok-4-latest'
                && $m[0]['role'] === 'system' && $m[2]['tool_calls'][0]['function']['name'] === 'get_balance'
                && $m[3] === ['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => '{"balance":1}'];
        })($r));
    }

    public function test_rate_limited_provider_is_skipped_and_cools_down(): void
    {
        Http::fake([
            self::GEMINI => Http::response(['error' => ['message' => 'quota']], 429, ['Retry-After' => '120']),
            self::GROK => Http::response(['choices' => [['message' => ['content' => 'From Grok'], 'finish_reason' => 'stop']]]),
        ]);
        $chain = ModelChain::general();
        $this->assertSame(['gemini', 'grok', 'offline'], $chain->providers());
        $this->assertSame('From Grok', $chain->write('x', 'y'));
        $this->assertSame('grok-4-latest', $chain->name());
        $this->assertTrue(FallbackModel::coolingDown('gemini'));

        // While Gemini cools down it is not even tried.
        $chain->write('x', 'z');
        Http::assertSentCount(3);
    }

    public function test_everything_down_falls_back_to_built_in_answers(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);
        $chain = ModelChain::general();
        $this->assertNull($chain->write('x', 'y')); // offline model writes nothing
        $this->assertSame('offline', $chain->name());
    }

    public function test_no_keys_means_the_offline_model_only(): void
    {
        config(['services.gemini.key' => null, 'services.grok.key' => null]);
        $this->assertSame(['offline'], ModelChain::general()->providers());
        $this->assertInstanceOf(FallbackModel::class, app(AssistantModel::class));
        $this->assertNull(ModelChain::forStudents());
    }

    public function test_student_chain_never_uses_providers_that_bar_children_or_train_on_data(): void
    {
        $this->assertNull(ModelChain::forStudents(), 'Gemini and Grok alone: no student chat');

        config(['services.anthropic.key' => 'a-key']);
        $this->assertSame(['claude'], ModelChain::forStudents()->providers());

        config(['services.grok.allows_minors' => true, 'services.grok.data_sharing' => true]);
        $this->assertSame(['claude'], ModelChain::forStudents()->providers(), 'training on children\'s chats is never allowed');

        config(['services.grok.data_sharing' => false]);
        $this->assertSame(['grok', 'claude'], ModelChain::forStudents()->providers());
    }

    public function test_pseudonyms_round_trip(): void
    {
        $p = new Pseudonyms;
        $this->assertSame('Pupil 1', $p->for('Ada Obi'));
        $this->assertSame('Pupil 2', $p->for('Bayo Lawal'));
        $this->assertSame('Pupil 1', $p->for('Ada Obi'));
        $this->assertSame('Ada Obi improved; Bayo Lawal needs help. Pupil 9 unknown.', $p->restore('Pupil 1 improved; Pupil 2 needs help. Pupil 9 unknown.'));
        $this->assertInstanceOf(OfflineModel::class, ModelChain::make('gemini') instanceof GeminiModel ? new OfflineModel : null);
    }

    public function test_groq_and_mistral_serve_staff_but_never_children(): void
    {
        config(['services.groq.key' => 'gq', 'services.mistral.key' => 'ms', 'services.gemini.key' => null, 'services.grok.key' => null,
            'services.groq.allows_minors' => false, 'services.ai.order' => ['groq', 'mistral', 'claude']]);
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(['error' => ['message' => 'rate limited']], 429),
            'https://api.mistral.ai/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'Mistral here.'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 9, 'completion_tokens' => 3]]),
        ]);

        $chain = ModelChain::general();
        $this->assertSame(['groq', 'mistral', 'offline'], $chain->providers());
        $this->assertSame('Mistral here.', $chain->write('Rules', 'Hello'));
        $this->assertSame('mistral-small-latest', $chain->name());

        // Mistral's free plan may train on requests; Groq's age rules are unconfirmed: neither serves children.
        $this->assertTrue(ModelChain::providers()['mistral']['trains_on_inputs']);
        $this->assertNull(ModelChain::forStudents());
        config(['services.mistral.training_opt_out' => true]);
        $this->assertFalse(ModelChain::providers()['mistral']['trains_on_inputs']);
        $this->assertNull(ModelChain::forStudents(), 'Mistral is still not cleared for under-18s');
    }

    public function test_the_parent_chat_skips_providers_that_train_on_inputs(): void
    {
        config(['services.groq.key' => 'gq', 'services.mistral.key' => 'ms', 'services.ai.order' => ['gemini', 'mistral', 'groq', 'grok', 'claude']]);
        $this->assertSame(['gemini', 'mistral', 'groq', 'grok', 'offline'], ModelChain::general()->providers());
        $this->assertSame(['groq', 'grok', 'offline'], ModelChain::private()->providers());

        $assistant = app(SchoolAssistant::class);
        $model = (new \ReflectionProperty($assistant, 'model'))->getValue($assistant);
        $this->assertSame(['groq', 'grok', 'offline'], $model->providers());

        config(['services.gemini.free_tier' => false]); // billing on: Gemini no longer trains on inputs
        $this->assertSame(['gemini', 'groq', 'grok', 'offline'], ModelChain::private()->providers());
    }
}
