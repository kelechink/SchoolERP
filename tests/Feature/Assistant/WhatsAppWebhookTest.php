<?php

namespace Tests\Feature\Assistant;

use App\Jobs\HandleAssistantMessage;
use App\Models\AiAssistant;
use App\Models\AiMessage;
use App\Services\Assistant\Llm\OfflineModel;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use AssistantFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildAssistantSchool();
        config(['services.whatsapp.app_secret' => 'test-secret', 'services.whatsapp.verify_token' => 'verify-me']);
    }

    private function payload(string $from, string $text, string $id = 'wamid.1', string $numberId = '555'): string
    {
        return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => $numberId],
            'messages' => [['from' => $from, 'id' => $id, 'type' => 'text', 'text' => ['body' => $text]]],
        ]]]]]]);
    }

    private function deliver(string $payload, ?string $signature = null)
    {
        $this->onPlatformSite();

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $payload, 'test-secret'),
        ], $payload);
    }

    public function test_subscription_is_verified_with_the_token(): void
    {
        $this->onPlatformSite();
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=abc123')->assertOk()->assertSee('abc123');
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=abc123')->assertForbidden();
    }

    public function test_unsigned_messages_are_rejected_and_each_message_is_handled_once(): void
    {
        $payload = $this->payload('2348031111111', 'What is my balance?');
        $this->deliver($payload, 'sha256=forged')->assertUnauthorized();
        Queue::assertNothingPushed();

        $this->deliver($payload)->assertOk();
        $this->deliver($payload)->assertOk();
        Queue::assertPushed(HandleAssistantMessage::class, 1);
        Queue::assertPushed(HandleAssistantMessage::class, fn ($job) => $job->schoolId === $this->school->id && $job->phone === '+2348031111111');
    }

    public function test_the_school_is_found_from_its_own_number_and_the_job_answers(): void
    {
        $this->inSchool($this->school, fn () => AiAssistant::first()->update(['whatsapp_phone_number_id' => '777']));
        $this->deliver($this->payload('2348039999999', 'Hello', 'wamid.2', '777'))->assertOk();
        Queue::assertPushed(HandleAssistantMessage::class, fn ($job) => $job->schoolId === $this->school->id);

        $this->useModel(new OfflineModel);
        (new HandleAssistantMessage($this->school->id, '+2348031111111', 'What is my balance?'))->handle(app(CurrentSchool::class));
        $this->inSchool($this->school, function () {
            $reply = AiMessage::where('role', 'assistant')->sole();
            $this->assertStringContainsString('50,000', $reply->body);
            $this->assertSame('whatsapp', $reply->channel);
        });
    }
}
