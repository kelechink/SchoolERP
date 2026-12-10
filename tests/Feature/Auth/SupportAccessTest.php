<?php

namespace Tests\Feature\Auth;

use App\Mail\SupportAccessStarted;
use App\Models\School;
use App\Models\SupportSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SupportAccessTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $bursar;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->school = $this->createSchool(['slug' => 'greenfield', 'name' => 'Greenfield']);
        $this->owner = $this->schoolUser($this->school, 'proprietor', ['email' => 'owner@greenfield.test']);
        $this->bursar = $this->schoolUser($this->school, 'bursar', ['name' => 'Bisi Bursar']);
        $this->admin = $this->platformAdmin(['name' => 'Tunde Support']);
    }

    /** Starts a visit from the back office and returns the arrival URL on the school's host. */
    private function startVisit(array $data = []): string
    {
        $response = $this->onAdminHost()->actingAs($this->admin)->post(route('admin.schools.support-access', $this->school), $data + [
            'as_user' => $this->bursar->ulid, 'reason' => 'Bursar says the JSS 2 invoice totals look wrong.', 'ticket_ref' => 'T-1042',
        ]);
        $response->assertRedirectContains('greenfield.'.config('figureedu.domain'));
        Auth::logout(); // sessions are per host in real life

        return parse_url($response->headers->get('Location'), PHP_URL_PATH);
    }

    public function test_a_visit_needs_a_reason_and_tells_the_school(): void
    {
        $this->onAdminHost()->actingAs($this->admin)->get(route('admin.schools.show', $this->school))->assertOk()->assertSee('Open read-only visit')->assertSee('Bisi Bursar');
        $this->post(route('admin.schools.support-access', $this->school), ['as_user' => $this->bursar->ulid, 'reason' => 'help'])->assertSessionHasErrors('reason');

        $this->startVisit();

        $visit = SupportSession::withoutGlobalScopes()->sole();
        $this->assertSame([$this->admin->id, $this->bursar->id, 'T-1042'], [$visit->admin_id, $visit->as_user_id, $visit->ticket_ref]);
        $this->assertEqualsWithDelta(30, now()->diffInMinutes($visit->expires_at), 1);
        Mail::assertQueued(SupportAccessStarted::class, fn ($m) => $m->hasTo('owner@greenfield.test') && $m->adminName === 'Tunde Support' && str_contains($m->reason, 'JSS 2'));
        $this->assertTrue(Activity::where('school_id', $this->school->id)->where('event', 'support_access')->exists());
    }

    public function test_the_visit_is_read_only_and_ends_on_time(): void
    {
        $path = $this->startVisit();

        $this->onSchool($this->school)->get($path)->assertRedirect(route('dashboard'));
        $this->assertSame($this->bursar->id, Auth::id());
        $this->get(route('dashboard'))->assertOk()->assertSee('Support visit as Bisi Bursar')->assertSee('End visit');

        // Nothing can be changed.
        $this->patch(route('profile.update'), ['name' => 'Changed', 'email' => 'x@y.test'])->assertForbidden();
        $this->assertSame('Bisi Bursar', $this->bursar->fresh()->name);

        // The link works once.
        Auth::logout();
        $this->flushSession()->get($path)->assertForbidden();

        // Time runs out: signed out on the next page.
        $this->actingAs($this->bursar)->withSession(['support_session' => SupportSession::withoutGlobalScopes()->sole()->id]);
        $this->travel(31)->minutes();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertNotNull(SupportSession::withoutGlobalScopes()->sole()->ended_at);
    }

    public function test_ending_the_visit_and_the_school_record(): void
    {
        $path = $this->startVisit();
        $this->onSchool($this->school)->get($path);
        $this->post(route('support-access.end'))->assertRedirectContains('/schools');
        $this->assertGuest();
        $this->assertNotNull(SupportSession::withoutGlobalScopes()->sole()->ended_at);

        $this->actingAs($this->owner)->get(route('security.show'))->assertOk()
            ->assertSee('Figuraid support visits')->assertSee('Tunde Support')->assertSee('JSS 2 invoice totals')->assertSee('Ended');
        $this->actingAs($this->bursar)->get(route('security.show'))->assertDontSee('Figuraid support visits');
    }

    public function test_school_can_turn_it_off_and_parents_cannot_be_impersonated(): void
    {
        $parent = $this->schoolUser($this->school, 'parent');
        $this->onAdminHost()->actingAs($this->admin)->post(route('admin.schools.support-access', $this->school), [
            'as_user' => $parent->ulid, 'reason' => 'Parent cannot see the report card.',
        ])->assertSessionHasErrors('as_user');

        $this->onSchool($this->school)->actingAs($this->owner)->put(route('security.support-access'), ['support_access' => '0'])->assertRedirect();
        $this->assertFalse($this->school->fresh()->setting('support_access'));
        $this->onAdminHost()->actingAs($this->admin)->post(route('admin.schools.support-access', $this->school), [
            'as_user' => $this->bursar->ulid, 'reason' => 'Bursar says the totals look wrong.',
        ])->assertSessionHas('error');
        $this->assertSame(0, SupportSession::withoutGlobalScopes()->count());

        // Only owners change it.
        $this->onSchool($this->school)->actingAs($this->bursar)->put(route('security.support-access'), ['support_access' => '1'])->assertForbidden();
    }

    public function test_a_token_for_one_school_does_not_open_another(): void
    {
        $path = $this->startVisit();
        $other = $this->createSchool(['slug' => 'other']);
        $this->onSchool($other)->get($path)->assertForbidden();
        $this->assertGuest();
    }
}
