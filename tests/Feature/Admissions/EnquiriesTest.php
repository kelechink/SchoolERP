<?php

namespace Tests\Feature\Admissions;

use App\Models\Application;
use App\Models\Enquiry;
use App\Models\Message;
use App\Models\MessageOptOut;
use App\Models\SchoolClass;
use App\Services\Admissions\Admissions;
use App\Services\Admissions\EnquiryDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EnquiriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake(['*' => Http::response(['status' => false, 'message' => 'not in tests'], 400)]);
    }

    public function test_walk_in_is_followed_up_until_they_apply_and_enrol(): void
    {
        $school = $this->schoolWithStructure(['jss'], ['plan' => 'plus']);
        $officer = $this->schoolUser($school, 'admin_officer');
        $jss1 = $this->inSchool($school, fn () => SchoolClass::where('name', 'JSS 1')->first());

        $this->onSchool($school)->actingAs($officer)->get(route('enquiries.index'))->assertOk()->assertSee('Open enquiries')->assertSee('New enquiry');
        $this->post(route('enquiries.store'), ['parent_name' => 'Mrs Ngozi Eze', 'phone' => '0803 123 0001', 'child_name' => 'Chisom',
            'school_class_id' => $jss1->id, 'source' => 'walk_in', 'auto_follow_up' => '1'])->assertRedirect();

        $enquiry = $this->inSchool($school, fn () => Enquiry::sole());
        $this->assertSame(['+2348031230001', 'contacted', 1], [$enquiry->phone, $enquiry->stage, $enquiry->follow_ups_sent]);
        $thanks = $this->inSchool($school, fn () => Message::where('kind', 'enquiry')->sole());
        $this->assertStringContainsString('Mrs Ngozi Eze, thank you for your interest', $thanks->body);
        $this->assertStringContainsString(route('apply.create'), $thanks->body); // admissions is on and open by default
        $this->assertTrue($enquiry->next_follow_up_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));

        // The same family enquiring again updates the record instead of duplicating it.
        $this->post(route('enquiries.store'), ['parent_name' => 'Ngozi Eze', 'phone' => '+2348031230001', 'source' => 'phone', 'notes' => 'Called back about fees'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'already enquired'));
        $this->assertSame(1, $this->inSchool($school, fn () => Enquiry::count()));

        // Day 3: the visit invitation goes out; day 7: the application link.
        $this->travel(3)->days();
        $this->assertSame(1, $this->inSchool($school, fn () => app(EnquiryDesk::class)->sendDue()));
        $this->assertSame(0, $this->inSchool($school, fn () => app(EnquiryDesk::class)->sendDue())); // nothing twice
        $this->travel(4)->days();
        $this->artisan('figureedu:enquiry-follow-ups', ['--school' => $school->slug])->assertSuccessful();
        $bodies = $this->inSchool($school, fn () => Message::where('kind', 'enquiry')->orderBy('id')->pluck('body'));
        $this->assertCount(3, $bodies);
        $this->assertStringContainsString('welcome to visit', $bodies[1]);
        $this->assertStringContainsString('admission into JSS 1', $bodies[2]);

        // The parent applies online with the same phone: the enquiry moves to "applied" and automatic messages stop.
        $application = $this->inSchool($school, fn () => app(Admissions::class)->submit([
            'first_name' => 'Chisom', 'last_name' => 'Eze', 'gender' => 'female', 'date_of_birth' => now()->subYears(11)->toDateString(),
            'school_class_id' => $jss1->id, 'parent_name' => 'Ngozi Eze', 'parent_phone' => '+2348031230001', 'relationship' => 'mother',
        ]));
        $enquiry->refresh();
        $this->assertSame(['applied', $application->id, null], [$enquiry->stage, $enquiry->application_id, $enquiry->next_follow_up_at]);
        $this->travel(30)->days();
        $this->assertSame(0, $this->inSchool($school, fn () => app(EnquiryDesk::class)->sendDue()));

        // Admission closes the loop.
        $this->inSchool($school, function () use ($application, $officer, $jss1) {
            $admissions = app(Admissions::class);
            $admissions->feePaid($application, 'cash');
            $admissions->offer($application->fresh(), $jss1->arms()->first(), null, null, $officer);
            $admissions->admit($application->fresh(), $officer);
        });
        $enquiry->refresh();
        $this->assertSame('enrolled', $enquiry->stage);
        $this->assertNotNull($enquiry->student_id);
        $this->assertNotNull($enquiry->converted_at);

        $this->get(route('enquiries.show', $enquiry))->assertOk()->assertSee('Enrolled as Eze Chisom')->assertSee('Applied online');
        $this->get(route('enquiries.index', ['view' => 'list']))->assertOk()->assertSee('Mrs Ngozi Eze');
        $this->get(route('enquiries.export'))->assertOk()->assertDownload();
    }

    public function test_public_form_stop_lost_and_board_moves(): void
    {
        $school = $this->schoolWithStructure(['jss']);
        $officer = $this->schoolUser($school, 'admin_officer');
        $teacher = $this->schoolUser($school, 'subject_teacher');

        $this->onSchool($school)->get(route('enquire.create'))->assertOk()->assertSee('Leave your details');
        $this->post(route('enquire.store'), ['parent_name' => 'Mr Bello', 'phone' => '0803 123 0002'])->assertSessionHasErrors('consent');
        $this->post(route('enquire.store'), ['parent_name' => 'Bot', 'phone' => '0803 123 0009', 'consent' => '1', 'website' => 'http://spam'])->assertRedirect();
        $this->post(route('enquire.store'), ['parent_name' => 'Mr Bello', 'phone' => '0803 123 0002', 'consent' => '1'])->assertRedirect(route('enquire.create'));
        $this->followRedirects($this->get(route('enquire.create')))->assertOk();

        $enquiry = $this->inSchool($school, fn () => Enquiry::sole());
        $this->assertSame('website', $enquiry->source);

        // A STOP reply ends the automatic messages.
        $this->inSchool($school, fn () => MessageOptOut::create(['phone' => $enquiry->phone]));
        $this->travel(4)->days();
        $this->assertSame(0, $this->inSchool($school, fn () => app(EnquiryDesk::class)->sendDue()));
        $this->assertFalse($enquiry->fresh()->auto_follow_up);

        // Teachers can't see enquiries; the officer drags a card to "Lost".
        $this->actingAs($teacher)->get(route('enquiries.index'))->assertForbidden();
        $this->actingAs($officer)->get(route('enquiries.index'))->assertOk()->assertSee('Mr Bello');
        $this->postJson(route('enquiries.act', $enquiry), ['action' => 'stage', 'stage' => 'lost', 'reason' => 'Moved to Kano'])->assertOk()->assertJson(['stage' => 'lost']);
        $this->assertSame(['lost', 'Moved to Kano'], [$enquiry->fresh()->stage, $enquiry->fresh()->lost_reason]);

        $this->post(route('enquiries.act', $enquiry), ['action' => 'call', 'body' => 'Called; family relocating.'])->assertSessionHas('status');
        $this->post(route('enquiries.act', $enquiry), ['action' => 'message', 'body' => 'Safe journey!'])->assertSessionHas('status');
        // recorded, thank-you, STOP, stage, call, message
        $this->assertSame(['note', 'message', 'note', 'stage', 'call', 'message'], $this->inSchool($school, fn () => $enquiry->activities()->reorder('id')->pluck('kind')->all()));
    }
}
