<?php

namespace Tests\Feature\Auth;

use App\Mail\NewDeviceSignIn;
use App\Models\School;
use App\Models\User;
use App\Services\Security\Devices;
use App\Services\Security\Totp;
use App\Services\Security\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->school = $this->createSchool();
    }

    /** A code for "now" that the replay guard has not seen yet. */
    private function code(User $user): string
    {
        Cache::forget('totp-step:u'.$user->id);

        return app(Totp::class)->code(app(TwoFactor::class)->secret($user->fresh()));
    }

    private function enable(User $user): array
    {
        app(TwoFactor::class)->begin($user);

        return app(TwoFactor::class)->confirm($user->fresh(), $this->code($user));
    }

    public function test_totp_matches_the_rfc_test_vectors(): void
    {
        $totp = app(Totp::class);
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        $this->assertSame('287082', $totp->code($secret, 59));
        $this->assertSame('081804', $totp->code($secret, 1111111109));
        $this->assertSame('005924', $totp->code($secret, 1234567890));
        $this->assertSame(32, strlen($totp->newSecret()));
    }

    public function test_setting_up_from_the_security_page(): void
    {
        $user = $this->schoolUser($this->school, 'bursar');
        $this->onSchool($this->school)->actingAs($user);
        $this->get(route('security.show'))->assertOk()->assertSee('Set up two-step sign-in');

        $this->post(route('security.begin'))->assertRedirect();
        $this->get(route('security.show'))->assertOk()->assertSee('<svg', false)->assertSee('Type this key instead');

        $this->post(route('security.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('security.confirm'), ['code' => $this->code($user)])
            ->assertRedirect(route('security.show'))->assertSessionHas('recovery_codes', fn ($c) => count($c) === 8);
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $this->assertStringNotContainsString(app(TwoFactor::class)->secret($user->fresh()), $user->fresh()->getRawOriginal('two_factor_secret'), 'secret stored encrypted');
    }

    public function test_sign_in_asks_for_the_code_and_accepts_a_recovery_code_once(): void
    {
        $user = $this->schoolUser($this->school, 'bursar', ['email' => 'b@school.test']);
        $codes = $this->enable($user);
        $this->onSchool($this->school);

        $this->post('/login', ['email' => 'b@school.test', 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Enter your code');

        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('two-factor.verify'), ['code' => strtolower($codes[0])])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(7, app(TwoFactor::class)->recoveryCodesLeft($user->fresh()));

        // The same recovery code fails next time.
        Auth::logout();
        $this->post('/login', ['email' => 'b@school.test', 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->post(route('two-factor.verify'), ['code' => $this->code($user)])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_used_code_cannot_be_replayed(): void
    {
        $user = $this->schoolUser($this->school, 'bursar');
        $this->enable($user);
        $code = $this->code($user);
        $this->assertTrue(app(TwoFactor::class)->check($user->fresh(), $code));
        $this->assertFalse(app(TwoFactor::class)->check($user->fresh(), $code));
    }

    public function test_too_many_wrong_codes_send_you_back_to_the_password(): void
    {
        $user = $this->schoolUser($this->school, 'bursar', ['email' => 'b@school.test']);
        $this->enable($user);
        $this->onSchool($this->school)->post('/login', ['email' => 'b@school.test', 'password' => 'password']);
        foreach (range(1, 5) as $i) {
            $this->post(route('two-factor.verify'), ['code' => '111111']);
        }
        $this->post(route('two-factor.verify'), ['code' => $this->code($user)])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_trusted_device_skips_the_code_for_thirty_days(): void
    {
        $user = $this->schoolUser($this->school, 'bursar', ['email' => 'b@school.test']);
        $this->enable($user);
        $this->onSchool($this->school)->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0');
        $this->post('/login', ['email' => 'b@school.test', 'password' => 'password']);
        $response = $this->post(route('two-factor.verify'), ['code' => $this->code($user), 'trust' => '1']);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === Devices::TRUST_COOKIE);
        $this->assertNotNull($cookie);
        Auth::logout();

        $this->withUnencryptedCookie(Devices::TRUST_COOKIE, $cookie->getValue())
            ->post('/login', ['email' => 'b@school.test', 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        // A stolen cookie does not work from another browser.
        Auth::logout();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Firefox/133.0')
            ->post('/login', ['email' => 'b@school.test', 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
    }

    public function test_required_roles_must_turn_it_on_before_anything_else(): void
    {
        $this->school->putSettings(['two_factor_roles' => ['bursar']]);
        $bursar = $this->schoolUser($this->school, 'bursar');
        $teacher = $this->schoolUser($this->school, 'class_teacher');
        $this->onSchool($this->school);

        $this->actingAs($teacher)->get(route('dashboard'))->assertOk();
        $this->actingAs($bursar)->get(route('dashboard'))->assertRedirect(route('security.show'));
        $this->get(route('security.show'))->assertOk()->assertSee('Required for your role');

        $this->enable($bursar);
        $this->actingAs($bursar->fresh())->get(route('dashboard'))->assertOk();
        $this->delete(route('security.disable'), ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertNotNull($bursar->fresh()->two_factor_confirmed_at);
    }

    public function test_platform_admins_need_it_when_the_platform_requires_it(): void
    {
        config(['figureedu.security.platform_two_factor' => true]);
        $this->onAdminHost()->actingAs($this->platformAdmin());
        $this->get(route('admin.schools.index'))->assertRedirect(route('security.show'));
        $this->get(route('security.show'))->assertOk();
    }

    public function test_proprietor_sets_policy_and_resets_a_lost_phone(): void
    {
        $owner = $this->schoolUser($this->school, 'proprietor');
        $bursar = $this->schoolUser($this->school, 'bursar');
        $this->enable($bursar);
        $this->onSchool($this->school)->actingAs($owner);

        $this->put(route('security.policy'), ['roles' => ['bursar', 'cashier', 'parent']])->assertRedirect();
        $this->assertSame(['bursar', 'cashier'], $this->school->fresh()->setting('two_factor_roles'));

        $this->post(route('users.reset-two-factor', $bursar))->assertRedirect();
        $this->assertNull($bursar->fresh()->two_factor_confirmed_at);

        $teacher = $this->schoolUser($this->school, 'class_teacher');
        $this->actingAs($teacher)->post(route('users.reset-two-factor', $owner))->assertForbidden();
        $this->put(route('security.policy'), ['roles' => []])->assertForbidden();
    }

    public function test_new_device_email_and_signing_out_elsewhere(): void
    {
        $user = $this->schoolUser($this->school, 'class_teacher', ['email' => 't@school.test']);
        $this->onSchool($this->school);
        $login = fn ($agent) => $this->withHeader('User-Agent', $agent)->post('/login', ['email' => 't@school.test', 'password' => 'password']);

        $login('Mozilla/5.0 (Windows NT 10.0) Chrome/130.0');
        Mail::assertNothingQueued(); // first device ever: nothing to compare with
        Auth::logout();
        $login('Mozilla/5.0 (Windows NT 10.0) Chrome/130.0');
        Mail::assertNothingQueued();
        Auth::logout();
        $login('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Safari/604.1');
        Mail::assertQueued(NewDeviceSignIn::class, fn ($m) => $m->hasTo('t@school.test') && $m->device->label === 'Safari on iPhone/iPad');
        $this->assertSame(2, $user->devices()->count());

        // Other sessions are deleted (database session driver in production).
        DB::table('sessions')->insert([
            ['id' => 'other-1', 'user_id' => $user->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'X', 'payload' => '', 'last_activity' => time()],
            ['id' => 'someone-else', 'user_id' => $this->schoolUser($this->school)->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'X', 'payload' => '', 'last_activity' => time()],
        ]);
        $token = $user->fresh()->remember_token;
        $this->post(route('security.sign-out-others'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('security.sign-out-others'), ['password' => 'password'])->assertRedirect(route('security.show'));
        $this->assertSame(['someone-else'], DB::table('sessions')->pluck('id')->all());
        $this->assertNotSame($token, $user->fresh()->remember_token);
    }
}
