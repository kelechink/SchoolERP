<?php

namespace Tests\Feature\Assistant;

use App\Models\AiAssistant;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\HandoverTicket;
use App\Models\Message;
use App\Services\Assistant\AssistantTools;
use App\Services\Assistant\Llm\OfflineModel;
use App\Services\Assistant\SchoolAssistant;
use App\Services\Portal\LoginCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use AssistantFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildAssistantSchool();
        $this->useModel(new OfflineModel);
    }

    public function test_handovers_land_in_the_right_inbox_and_staff_reply_on_whatsapp(): void
    {
        $this->inSchool($this->school, function () {
            app(SchoolAssistant::class)->handle($this->conversationFor($this->obi), 'I want to complain about the teacher', 'whatsapp');
            $ade = $this->conversationFor($this->ade);
            app(AssistantTools::class)->handover($ade, ['category' => 'fees', 'summary' => 'Asks about a refund of the bus fee.']);
        });

        $bursar = $this->schoolUser($this->school, 'bursar');
        $this->onSchool($this->school)->actingAs($bursar);
        $this->get(route('assistant.inbox'))->assertOk()->assertSee('refund of the bus fee')->assertDontSee('complain about the teacher');

        $principal = $this->schoolUser($this->school, 'principal', ['name' => 'Mrs Head']);
        $this->actingAs($principal)->get(route('assistant.inbox'))->assertOk()->assertSee('Mrs Ngozi Obi');

        $conversation = $this->inSchool($this->school, fn () => AiConversation::where('guardian_id', $this->obi->id)->sole());
        $this->get(route('assistant.conversations.show', $conversation))->assertOk()->assertSee('complain about the teacher');
        $this->post(route('assistant.conversations.reply', $conversation), ['body' => 'We are sorry. Please come in tomorrow at 9am.'])->assertSessionHas('status');

        $this->inSchool($this->school, function () use ($conversation) {
            $sent = Message::where('kind', 'staff_reply')->sole();
            $this->assertSame($this->obi->phone, $sent->to);
            $this->assertStringContainsString('Mrs Head', $sent->body);
            $this->assertSame('staff', AiMessage::latest('id')->first()->role);
            $this->assertNotNull($conversation->fresh()->staff_read_at);
        });

        $ticket = $this->inSchool($this->school, fn () => HandoverTicket::where('category', 'complaint')->sole());
        $this->post(route('assistant.tickets.resolve', $ticket))->assertSessionHas('status');
        $this->inSchool($this->school, fn () => $this->assertSame(['resolved', 'assistant'], [$ticket->fresh()->status, $conversation->fresh()->status]));
    }

    public function test_held_replies_are_approved_or_discarded_by_staff(): void
    {
        $held = $this->inSchool($this->school, function () {
            AiAssistant::first()->update(['approval_kinds' => ['assistant_reply']]);

            return app(SchoolAssistant::class)->handle($this->conversationFor($this->obi), 'What is my balance?', 'whatsapp');
        });
        $this->assertSame('pending_approval', $held->status);

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'));
        $this->get(route('assistant.inbox'))->assertSee('Approve and send');
        $this->post(route('assistant.messages.approve', $held), ['body' => 'Edited: Ada owes ₦50,000.', 'decision' => 'send'])->assertSessionHas('status');

        $this->inSchool($this->school, function () use ($held) {
            $this->assertSame('queued', $held->fresh()->status);
            $this->assertSame('Edited: Ada owes ₦50,000.', Message::where('kind', 'assistant_reply')->sole()->body);
        });
    }

    public function test_parent_portal_chat_end_to_end(): void
    {
        $parent = $this->inSchool($this->school, fn () => app(LoginCodes::class)->userFor($this->obi->phone));
        $this->onSchool($this->school)->actingAs($parent);

        $this->get(route('portal.home'))->assertOk()->assertSee('Chat with the school');
        $this->get(route('portal.chat'))->assertOk()->assertSee('When does school resume?');
        $this->post(route('portal.chat.send'), ['body' => 'Send me the link to pay fees'])->assertRedirect(route('portal.chat'));
        $this->get(route('portal.chat'))->assertSee('/pay/', false)->assertSee('50,000');

        $this->post(route('portal.chat.human'), ['category' => 'academic', 'body' => 'Can I see the maths teacher on Monday?'])->assertSessionHas('status');
        $this->inSchool($this->school, function () {
            $ticket = HandoverTicket::sole();
            $this->assertSame(['academic', 'parent_request', 'principal'], [$ticket->category, $ticket->reason, $ticket->assigned_role]);
            // The portal chat costs nothing: no WhatsApp message was sent.
            $this->assertSame(0, Message::whereIn('kind', ['assistant_reply', 'staff_reply'])->count());
            // One conversation per parent across both channels.
            app(SchoolAssistant::class)->handle(AiConversation::forPhone($this->obi->phone, 'whatsapp'), 'Hi', 'whatsapp');
            $this->assertSame(1, AiConversation::count());
        });
    }

    public function test_settings_save_and_turn_off(): void
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'));
        $this->get(route('assistant.settings'))->assertOk();
        $this->put(route('assistant.settings.update'), [
            'enabled' => '0', 'name' => 'Greenie', 'tone' => 'formal', 'jobs' => ['answer_parents', 'handover'], 'approve_replies' => '1',
            'monthly_message_cap' => 500, 'rate_limit_per_hour' => 10, 'quiet_start' => '20:00', 'quiet_end' => '06:30',
        ])->assertSessionHas('status');

        $this->inSchool($this->school, function () {
            $a = AiAssistant::first();
            $this->assertSame([false, 'Greenie', 'formal', ['assistant_reply'], 500], [$a->enabled, $a->name, $a->tone, $a->approval_kinds, $a->monthly_message_cap]);
            $this->assertSame(['start' => '20:00', 'end' => '06:30'], $this->school->fresh()->setting('quiet_hours'));
        });
    }
}
