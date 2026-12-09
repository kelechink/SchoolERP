<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LoginScopingTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_only_sign_in_on_own_school_host(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $userA = $this->schoolUser($schoolA);

        $this->onSchool($schoolB)->post('/login', ['email' => $userA->email, 'password' => 'password']);
        $this->assertGuest();

        $this->onSchool($schoolA)->post('/login', ['email' => $userA->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($userA);
    }

    public function test_same_email_can_have_separate_logins_in_two_schools(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $parentA = $this->schoolUser($schoolA, 'parent', ['email' => 'mama@example.com', 'password' => 'password-a-123']);
        $parentB = $this->schoolUser($schoolB, 'parent', ['email' => 'mama@example.com', 'password' => 'password-b-123']);

        $this->onSchool($schoolB)->post('/login', ['email' => 'mama@example.com', 'password' => 'password-a-123']);
        $this->assertGuest();

        $this->post('/login', ['email' => 'mama@example.com', 'password' => 'password-b-123']);
        $this->assertAuthenticatedAs($parentB);
        $this->assertNotSame($parentA->id, $parentB->id);
    }

    public function test_school_users_cannot_sign_in_to_back_office(): void
    {
        $school = $this->createSchool();
        $user = $this->schoolUser($school, 'proprietor');

        $this->onAdminHost()->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_platform_admin_signs_in_to_back_office_only(): void
    {
        $school = $this->createSchool();
        $admin = $this->platformAdmin(['email' => 'ops@figuraid.test']);

        $this->onSchool($school)->post('/login', ['email' => 'ops@figuraid.test', 'password' => 'password']);
        $this->assertGuest();

        $this->onAdminHost()->post('/login', ['email' => 'ops@figuraid.test', 'password' => 'password'])
            ->assertRedirect(route('admin.schools.index'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_disabled_users_cannot_sign_in(): void
    {
        $school = $this->createSchool();
        $user = $this->schoolUser($school, attributes: ['is_active' => false]);

        $this->onSchool($school)->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_lockout_after_five_failed_attempts_lasts_fifteen_minutes(): void
    {
        $school = $this->createSchool();
        $user = $this->schoolUser($school);
        $this->onSchool($school);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(14)->minutes();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();

        $this->travel(2)->minutes();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_reset_link_points_at_school_host(): void
    {
        Notification::fake();
        $school = $this->createSchool();
        $user = $this->schoolUser($school);

        $this->onSchool($school)->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class,
            function ($notification) use ($user, $school) {
                $url = $notification->toMail($user)->actionUrl;

                return str_contains($url, '://'.$school->platformHost().'/reset-password/');
            });
    }

    public function test_password_reset_cannot_target_another_schools_user(): void
    {
        Notification::fake();
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $userB = $this->schoolUser($schoolB);

        $this->onSchool($schoolA)->post('/forgot-password', ['email' => $userB->email]);

        Notification::assertNothingSent();
    }

    public function test_successful_login_records_last_login(): void
    {
        $school = $this->createSchool();
        $user = $this->schoolUser($school);

        $this->onSchool($school)->post('/login', ['email' => $user->email, 'password' => 'password']);

        app(CurrentSchool::class)->set($school);
        $this->assertNotNull(User::find($user->id)->last_login_at);
    }
}
