<?php

namespace Tests\Feature\Engagement;

use App\Jobs\HandleAssistantMessage;
use App\Jobs\SendMessage;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use App\Services\Messaging\Channels\WhatsAppCloudChannel;
use App\Services\Messaging\Messenger;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SchoolWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(12, 0)->utc());
        config(['services.whatsapp.token' => 'PLATFORM-TOKEN', 'services.whatsapp.phone_number_id' => '100000', 'services.whatsapp.template' => 'figureedu_notice',
            'services.whatsapp.app_secret' => 'platform-secret', 'services.whatsapp.url' => 'https://graph.test/v21.0']);
        $this->app->bind('figureedu.channel.whatsapp', fn () => new WhatsAppCloudChannel);
    }

    private string $templateStatus = 'APPROVED';

    private function metaFake(string $templateStatus = 'APPROVED'): void
    {
        $this->templateStatus = $templateStatus;
        Http::fake([
            'graph.test/v21.0/*/messages' => Http::response(['messages' => [['id' => 'wamid.sent']]]),
            'graph.test/v21.0/999888/message_templates*' => fn () => Http::response(['data' => [['name' => 'school_notice', 'status' => $this->templateStatus]]]),
            'graph.test/v21.0/222333444*' => Http::response(['display_phone_number' => '+234 803 555 0101', 'verified_name' => 'Greenfield College', 'quality_rating' => 'GREEN']),
        ]);
    }

    public function test_school_connects_its_own_number_and_messages_go_out_from_it(): void
    {
        $school = $this->schoolWithStructure(['jss'], ['name' => 'Greenfield College']);
        $other = $this->schoolWithStructure(['jss'], ['slug' => 'other']);
        $proprietor = $this->schoolUser($school, 'proprietor');
        $this->metaFake('PENDING');

        $this->onSchool($school)->actingAs($proprietor)->get(route('whatsapp.show'))->assertOk()
            ->assertSee('The shared FigureEdu number')->assertSee('Connect your own number');

        // A template still waiting for Meta's approval keeps the school on the shared number.
        $form = ['phone_number_id' => '222333444', 'business_account_id' => '999888', 'access_token' => 'EAAG-school-token-0123456789',
            'template' => 'school_notice', 'template_language' => 'en'];
        $this->put(route('whatsapp.save'), $form)->assertSessionHas('error', fn ($e) => str_contains($e, 'is PENDING at Meta'))->assertSessionMissing('_old_input.access_token');
        $account = $this->inSchool($school, fn () => WhatsAppAccount::sole());
        $this->assertSame('failed', $account->status);
        $this->assertNotSame('EAAG-school-token-0123456789', DB::table('whatsapp_accounts')->value('access_token')); // encrypted at rest
        $this->assertSame('EAAG-school-token-0123456789', $account->access_token);

        // Approved: checking again connects it, without re-entering the token.
        $this->templateStatus = 'APPROVED';
        $this->post(route('whatsapp.check'))->assertSessionHas('status', fn ($s) => str_contains($s, '+234 803 555 0101'));
        $this->get(route('whatsapp.show'))->assertSee('+234 803 555 0101')->assertSee('Greenfield College')->assertSee('Connected')
            ->assertDontSee('EAAG-school-token-0123456789')->assertSee($account->verify_token)->assertSee(route('webhooks.whatsapp.school', $account->webhook_key));

        // A parent message goes out from the school's number with its own token and template.
        $msg = $this->inSchool($school, fn () => app(Messenger::class)->send('08031111111', 'Results are out.', 'broadcast'));
        (new SendMessage($school->id, $msg->id))->handle(app(CurrentSchool::class));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/222333444/messages') && $r->hasHeader('Authorization', 'Bearer EAAG-school-token-0123456789')
            && $r['template']['name'] === 'school_notice' && $r['template']['components'][0]['parameters'][0]['text'] === 'Results are out.');
        $this->assertSame(['sent', 'own'], $this->inSchool($school, fn () => [$msg->fresh()->status, $msg->fresh()->sender]));

        // Another school still uses the shared FigureEdu number.
        $theirs = $this->inSchool($other, fn () => app(Messenger::class)->send('08032222222', 'Hello', 'broadcast'));
        (new SendMessage($other->id, $theirs->id))->handle(app(CurrentSchool::class));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/100000/messages') && $r->hasHeader('Authorization', 'Bearer PLATFORM-TOKEN'));
        $this->assertSame('shared', $this->inSchool($other, fn () => $theirs->fresh()->sender));

        // Pausing falls back to the shared number; another school can't claim the same number.
        $this->post(route('whatsapp.toggle'))->assertSessionHas('status', fn ($s) => str_contains($s, 'Paused'));
        $this->assertNull($this->inSchool($school, fn () => WhatsAppAccount::live()));
        $this->onSchool($other)->actingAs($this->schoolUser($other, 'proprietor'))->put(route('whatsapp.save'), $form)->assertSessionHasErrors('phone_number_id');

        // A teacher can't see or change it.
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'subject_teacher'))->get(route('whatsapp.show'))->assertForbidden();

        // Disconnecting deletes the token.
        $this->actingAs($proprietor)->delete(route('whatsapp.destroy'))->assertRedirect();
        $this->assertSame(0, DB::table('whatsapp_accounts')->count());
    }

    public function test_replies_to_a_schools_own_number_reach_that_school_only(): void
    {
        $school = $this->schoolWithStructure();
        $account = $this->inSchool($school, fn () => WhatsAppAccount::create(['phone_number_id' => '222333444', 'access_token' => 'EAAG-token-abcdefghijklmnop',
            'app_secret' => 'school-secret', 'status' => 'connected']));
        $url = '/webhooks/whatsapp/s/'.$account->webhook_key;
        $this->onPlatformSite();

        $this->get($url.'?hub_mode=subscribe&hub_verify_token='.$account->verify_token.'&hub_challenge=xyz')->assertOk()->assertSee('xyz');
        $this->get($url.'?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=xyz')->assertForbidden();
        $this->get('/webhooks/whatsapp/s/nope?hub_mode=subscribe&hub_verify_token=x')->assertNotFound();

        $payload = fn (string $numberId) => json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => $numberId],
            'messages' => [['from' => '2348037777777', 'id' => 'wamid.'.$numberId, 'type' => 'text', 'text' => ['body' => 'Hello']]]]]]]]]);
        $post = fn (string $body, string $secret) => $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], $body);

        $post($payload('222333444'), 'platform-secret')->assertUnauthorized(); // must be the school's app secret
        $post($payload('222333444'), 'school-secret')->assertOk();
        $post($payload('555'), 'school-secret')->assertOk(); // another number on this URL is ignored
        Queue::assertPushed(HandleAssistantMessage::class, 1);
        Queue::assertPushed(HandleAssistantMessage::class, fn ($job) => $job->schoolId === $school->id && $job->phone === '+2348037777777');
        $this->assertNotNull($account->fresh()->webhook_seen_at);

        // The shared webhook also finds the school from its own number.
        $shared = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '222333444'],
            'messages' => [['from' => '2348038888888', 'id' => 'wamid.shared', 'type' => 'text', 'text' => ['body' => 'Hi']]]]]]]]]);
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $shared, 'platform-secret')], $shared)->assertOk();
        Queue::assertPushed(HandleAssistantMessage::class, fn ($job) => $job->schoolId === $school->id && $job->phone === '+2348038888888');
    }
}
