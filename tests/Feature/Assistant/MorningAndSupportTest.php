<?php

namespace Tests\Feature\Assistant;

use App\Models\AiConversation;
use App\Models\AssistantSummary;
use App\Models\InvoiceLine;
use App\Models\Message;
use App\Models\PaymentPromise;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Assistant\SchoolAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MorningAndSupportTest extends TestCase
{
    use AssistantFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildAssistantSchool();
        $this->useModel(new OfflineModel);
    }

    public function test_morning_run_reminds_promises_marks_kept_ones_and_writes_the_summary(): void
    {
        $this->inSchool($this->school, function () {
            app(SchoolAssistant::class)->handle(AiConversation::forPhone($this->obi->phone, 'whatsapp'), 'When does school resume?', 'whatsapp');
            PaymentPromise::create(['guardian_id' => $this->obi->id, 'student_id' => $this->ada->id, 'promised_on' => today(), 'balance_kobo' => 5_000_000]);
            PaymentPromise::create(['guardian_id' => $this->ade->id, 'student_id' => $this->kemi->id, 'promised_on' => today()->addDays(3), 'balance_kobo' => 8_000_000]);
            InvoiceLine::where('amount_kobo', 8_000_000)->update(['paid_kobo' => 8_000_000]); // Kemi's family paid early
        });

        $this->artisan('figureedu:assistant-morning')->assertSuccessful();

        $this->inSchool($this->school, function () {
            $reminder = Message::where('kind', 'promise_reminder')->sole();
            $this->assertSame($this->obi->phone, $reminder->to);
            $this->assertStringContainsString('/pay/', $reminder->body);
            $this->assertSame(['reminded', 'kept'], PaymentPromise::orderBy('id')->pluck('status')->all());

            $summary = AssistantSummary::sole();
            $this->assertSame(1, $summary->stats['parent_messages']);
            $this->assertStringContainsString('1 messages from 1 parents', $summary->body);
        });

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));
        $this->get(route('assistant.inbox'))->assertOk()->assertSee('Morning summary');
    }

    public function test_out_of_hours_support_gets_an_ai_first_reply_that_does_not_count_as_figuraids_response(): void
    {
        $this->travelTo(now()->setTimezone('Africa/Lagos')->next('Saturday')->setTime(23, 0)->utc());
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'));
        $this->post(route('support.store'), ['subject' => 'Payment missing', 'category' => 'payments', 'priority' => 'normal', 'body' => 'A parent paid but it is not showing.']);

        $this->inSchool($this->school, function () {
            $ticket = SupportTicket::sole();
            $ai = SupportMessage::where('is_ai', true)->sole();
            $this->assertStringContainsString('nightly reconciliation', $ai->body);
            $this->assertStringContainsString('on-call', $ai->body);
            $this->assertNull($ticket->first_response_at);
            $this->assertSame('open', $ticket->status);
        });

        // In working hours there is no AI reply.
        $this->travelTo(now()->setTimezone('Africa/Lagos')->next('Tuesday')->setTime(11, 0)->utc());
        $this->post(route('support.store'), ['subject' => 'Training', 'category' => 'training', 'priority' => 'low', 'body' => 'Can you train our new bursar?']);
        $this->inSchool($this->school, fn () => $this->assertSame(1, SupportMessage::where('is_ai', true)->count()));
    }

    public function test_figuraid_sees_each_schools_health(): void
    {
        $this->inSchool($this->school, fn () => app(SchoolAssistant::class)->handle(AiConversation::forPhone($this->obi->phone, 'portal'), 'I want to complain', 'portal'));
        $this->onAdminHost()->actingAs($this->platformAdmin());
        $this->get(route('admin.health.index'))->assertOk()->assertSee('Greenfield Academy')->assertSee('no visit')->assertSee('Last login: bursar');

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'));
        $this->get('http://admin.'.config('figureedu.domain').'/health')->assertStatus(403);
    }
}
