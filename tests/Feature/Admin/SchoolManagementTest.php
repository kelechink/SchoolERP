<?php

namespace Tests\Feature\Admin;

use App\Models\School;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolManagementTest extends TestCase
{
    use RefreshDatabase;

    private function validSchool(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kings Heritage Academy',
            'slug' => 'kingsheritage',
            'plan' => 'plus',
            'email' => 'info@kings.test',
            'phone' => '+2348030000001',
            'address' => 'Wuse 2, Abuja',
            'primary_colour' => '#123456',
            'secondary_colour' => '#abcdef',
            'setup_fee_status' => 'unpaid',
            'is_founding' => '1',
            'proprietor_name' => 'Dr. Ngozi Eze',
            'proprietor_email' => 'Ngozi@Kings.test',
            'proprietor_phone' => '+2348030000002',
        ], $overrides);
    }

    public function test_platform_admin_creates_school_with_roles_modules_and_invited_proprietor(): void
    {
        Notification::fake();
        $admin = $this->platformAdmin();

        $this->onAdminHost()->actingAs($admin)
            ->post(route('admin.schools.store'), $this->validSchool())
            ->assertRedirect();

        $school = School::where('slug', 'kingsheritage')->firstOrFail();
        $this->assertTrue($school->is_founding);
        $this->assertTrue($school->hasModule('ai_assistant'));   // plus
        $this->assertFalse($school->hasModule('payroll'));       // complete
        $this->assertFalse($school->hasModule('bus_tracking'));  // add-on

        app(CurrentSchool::class)->set($school);
        $proprietor = User::where('email', 'ngozi@kings.test')->firstOrFail();
        $this->assertTrue($proprietor->hasRole('proprietor'));
        $this->assertSame(
            count(config('figureedu.school_roles')),
            Role::where('school_id', $school->id)->count(),
        );

        Notification::assertSentTo($proprietor, ResetPassword::class);

        $this->assertDatabaseHas('activity_log', [
            'school_id' => $school->id,
            'subject_type' => School::class,
            'event' => 'created',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_slug_rules(): void
    {
        $admin = $this->platformAdmin();
        $this->createSchool(['slug' => 'taken']);
        $this->onAdminHost()->actingAs($admin);

        foreach (['admin', 'taken', 'Bad Slug', 'a', '-dash'] as $slug) {
            $this->post(route('admin.schools.store'), $this->validSchool(['slug' => $slug]))
                ->assertSessionHasErrors('slug');
        }
    }

    public function test_platform_admin_updates_school_status_and_modules(): void
    {
        $admin = $this->platformAdmin();
        $school = $this->createSchool(['plan' => 'essentials']);

        $this->onAdminHost()->actingAs($admin)
            ->put(route('admin.schools.update', $school), array_merge($this->validSchool([
                'slug' => $school->slug,
                'plan' => 'essentials',
                'status' => 'read_only',
            ]), ['modules' => ['students', 'results', 'bus_tracking']]))
            ->assertRedirect(route('admin.schools.show', $school));

        $school->refresh()->unsetRelation('modules');
        $this->assertSame('read_only', $school->status);
        $this->assertTrue($school->hasModule('bus_tracking'));
        $this->assertFalse($school->hasModule('fees'));
    }

    public function test_custom_domains_can_be_added_and_removed(): void
    {
        $admin = $this->platformAdmin();
        $school = $this->createSchool();
        $this->onAdminHost()->actingAs($admin);

        $this->post(route('admin.schools.domains.store', $school), ['domain' => 'StMarysAbuja.com.ng'])
            ->assertSessionHasNoErrors();
        $domain = $school->domains()->firstOrFail();
        $this->assertSame('stmarysabuja.com.ng', $domain->domain);

        $this->post(route('admin.schools.domains.store', $school), ['domain' => 'evil.figureedu.test'])
            ->assertSessionHasErrors('domain');
        $this->post(route('admin.schools.domains.store', $school), ['domain' => 'stmarysabuja.com.ng'])
            ->assertSessionHasErrors('domain');

        $this->delete(route('admin.schools.domains.destroy', [$school, $domain]))->assertRedirect();
        $this->assertDatabaseMissing('school_domains', ['id' => $domain->id]);
    }

    public function test_domain_of_another_school_cannot_be_removed_through_this_school(): void
    {
        $admin = $this->platformAdmin();
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $domainB = $schoolB->domains()->create(['domain' => 'bschool.com.ng']);

        $this->onAdminHost()->actingAs($admin)
            ->delete(route('admin.schools.domains.destroy', [$schoolA, $domainB]))
            ->assertNotFound();
    }

    public function test_school_users_cannot_reach_back_office(): void
    {
        $school = $this->createSchool();
        $proprietor = $this->schoolUser($school, 'proprietor');

        $this->onAdminHost()->actingAs($proprietor)->get(route('admin.schools.index'))->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->onAdminHost()->get(route('admin.schools.index'))->assertRedirect(route('login'));
    }

    public function test_school_list_shows_all_schools(): void
    {
        $admin = $this->platformAdmin();
        $this->createSchool(['name' => 'Alpha Academy']);
        $this->createSchool(['name' => 'Beta College']);

        $this->onAdminHost()->actingAs($admin)
            ->get(route('admin.schools.index'))
            ->assertOk()
            ->assertSee('Alpha Academy')
            ->assertSee('Beta College');
    }

    public function test_back_office_pages_render(): void
    {
        $admin = $this->platformAdmin();
        $school = $this->createSchool(['name' => 'Gamma Schools']);
        $school->domains()->create(['domain' => 'gamma.com.ng']);
        $this->onAdminHost()->actingAs($admin);

        $this->get(route('admin.schools.create'))->assertOk()->assertSee('Proprietor');
        $this->get(route('admin.schools.show', $school))->assertOk()->assertSee('gamma.com.ng');
        $this->get(route('admin.schools.edit', $school))->assertOk()->assertSee('Modules');
    }

    public function test_school_urls_use_ulids_not_sequential_ids(): void
    {
        $admin = $this->platformAdmin();
        $school = $this->createSchool();

        $this->assertStringContainsString($school->ulid, route('admin.schools.show', $school));
        $this->onAdminHost()->actingAs($admin)->get('/schools/'.$school->id)->assertNotFound();
    }
}
