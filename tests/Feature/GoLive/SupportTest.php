<?php

namespace Tests\Feature\GoLive;

use App\Models\Message;
use App\Models\SiteVisit;
use App\Models\SupportTicket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_school_raises_a_ticket_figuraid_replies_and_response_time_is_recorded(): void
    {
        Queue::fake();
        Storage::fake('local');
        config(['figureedu.support.oncall_phone' => '+2348099999999']);
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(23, 0)->utc()); // out of hours
        $school = $this->createSchool(['name' => 'Greenfield School']);
        $bursar = $this->schoolUser($school, 'bursar');

        $this->onSchool($school)->actingAs($bursar);
        $this->post(route('support.store'), [
            'subject' => 'Transfers not showing', 'category' => 'payments', 'priority' => 'low',
            'body' => 'Three parents paid by transfer this morning.', 'attachment' => UploadedFile::fake()->image('screen.png'),
        ])->assertRedirect();

        $ticket = $this->inSchool($school, fn () => SupportTicket::sole());
        $this->assertSame('urgent', $ticket->priority, 'payments problems are always urgent');
        $this->inSchool($school, function () {
            $alert = Message::where('kind', 'support_alert')->sole();
            $this->assertSame('+2348099999999', $alert->to);
            $this->assertNull($alert->send_after, 'on-call alerts ignore quiet hours');
        });
        $this->get(route('support.show', $ticket))->assertOk()->assertSee('Three parents paid')->assertSee('screen.png');

        // Figuraid answers from the back office 20 minutes later.
        $this->travel(20)->minutes();
        $admin = $this->platformAdmin();
        $this->onAdminHost()->actingAs($admin);
        $this->get(route('admin.support.index'))->assertOk()->assertSee('Greenfield School')->assertSee('Transfers not showing');
        $this->post(route('admin.support.reply', $ticket->ulid), ['body' => 'Fixed: the webhook URL was wrong.'])->assertSessionHas('status');

        $ticket = $this->inSchool($school, fn () => $ticket->fresh());
        $this->assertSame('waiting', $ticket->status);
        $this->assertSame(20, $ticket->responseMinutes());

        // The school replies (reopening it), then marks it solved.
        $this->onSchool($school)->actingAs($bursar);
        $this->post(route('support.reply', $ticket), ['body' => 'Thanks, all showing now.'])->assertSessionHas('status');
        $this->assertSame('open', $this->inSchool($school, fn () => $ticket->fresh()->status));
        $this->post(route('support.resolve', $ticket))->assertSessionHas('status');
        $this->assertNotNull($this->inSchool($school, fn () => $ticket->fresh()->resolved_at));

        // Teachers have no support room.
        $this->actingAs($this->schoolUser($school, 'subject_teacher'))->get(route('support.index'))->assertForbidden();
    }

    public function test_figuraid_records_a_visit_and_the_proprietor_signs_it_off(): void
    {
        $school = $this->createSchool();
        $this->onAdminHost()->actingAs($this->platformAdmin());
        $this->post(route('admin.visits.store'), ['school_id' => $school->id, 'visited_on' => today()->toDateString(), 'visitor' => 'Tola (Figuraid)', 'work_done' => 'Trained 6 new teachers on the score grid.'])
            ->assertSessionHas('status');

        $this->onSchool($school)->actingAs($proprietor = $this->schoolUser($school, 'proprietor'));
        $visit = $this->inSchool($school, fn () => SiteVisit::sole());
        $this->get(route('support.index'))->assertSee('Trained 6 new teachers')->assertSee('Sign off this visit');
        $this->post(route('support.visits.sign', $visit))->assertSessionHas('status');
        $this->assertSame($proprietor->id, $this->inSchool($school, fn () => $visit->fresh()->signed_off_by));
    }
}
