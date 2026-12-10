<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HostResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_subdomain_resolves(): void
    {
        $school = $this->createSchool(['name' => 'Royal Crest Academy']);

        $this->get('http://'.$school->platformHost().'/login')
            ->assertOk()
            ->assertSee('Royal Crest Academy');
    }

    public function test_custom_domain_resolves(): void
    {
        $school = $this->createSchool(['name' => 'St Marys Abuja']);
        $school->domains()->create(['domain' => 'stmarysabuja.com.ng']);

        $this->get('http://stmarysabuja.com.ng/login')->assertOk()->assertSee('St Marys Abuja');
    }

    public function test_unknown_hosts_get_404(): void
    {
        $this->get('http://nosuchschool.figureedu.test/login')->assertNotFound();
        $this->get('http://unknown-domain.com.ng/login')->assertNotFound();
        $this->get('http://a.b.figureedu.test/login')->assertNotFound();
    }

    public function test_platform_site_has_no_login(): void
    {
        $this->get('http://figureedu.test/')->assertOk()->assertSee('FigureEdu');
        $this->get('http://figureedu.test/login')->assertNotFound();
        $this->get('http://figureedu.test/dashboard')->assertNotFound();
    }

    public function test_school_routes_are_not_served_on_admin_host(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)->get('http://admin.figureedu.test/dashboard')->assertNotFound();
    }

    public function test_suspended_school_is_unavailable(): void
    {
        $school = $this->createSchool(['status' => 'suspended']);
        $user = $this->schoolUser($school, 'proprietor');

        $this->onSchool($school)->actingAs($user)->get('/dashboard')->assertStatus(503);
    }

    public function test_read_only_school_can_view_but_not_change(): void
    {
        $school = $this->createSchool(['status' => 'read_only']);
        $user = $this->schoolUser($school, 'proprietor');

        $this->onSchool($school)->actingAs($user);
        $this->get('/dashboard')->assertOk()->assertSee('read-only');
        $this->patch('/profile', ['name' => 'New', 'email' => $user->email])->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
    }

    public function test_plan_decides_enabled_modules(): void
    {
        $school = $this->createSchool(['plan' => 'essentials']);

        $this->assertTrue($school->hasModule('results'));
        $this->assertFalse($school->hasModule('payroll'));
        $this->assertFalse($school->hasModule('bus_tracking'));
    }

    public function test_security_headers_are_sent(): void
    {
        $school = $this->createSchool();

        $this->get('http://'.$school->platformHost().'/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy')
            ->assertHeader('Permissions-Policy')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_inline_scripts_carry_the_nonce_and_inline_handlers_are_refused(): void
    {
        $school = $this->schoolWithStructure(['jss']);
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'proprietor'));

        foreach ([route('dashboard'), route('fees.payments'), route('security.show')] as $url) {
            $response = $this->get($url)->assertOk();
            $policy = $response->headers->get('Content-Security-Policy');
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+' 'unsafe-eval'/", $policy);
            $this->assertStringNotContainsString('unsafe-inline', str($policy)->betweenFirst('script-src', ';'));
            preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $m);

            preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', $response->getContent(), $inline);
            $this->assertNotEmpty($inline[1]);
            foreach ($inline[1] as $attributes) {
                $this->assertStringContainsString('nonce="'.$m[1].'"', $attributes, "Inline script without the nonce on {$url}");
            }
            $this->assertDoesNotMatchRegularExpression('/<[^>]+\son(click|submit|change|input|load)=/i', $response->getContent(), "Inline handler on {$url}");
        }

        // Every view: no inline handlers, no inline script without a nonce.
        foreach (File::allFiles(resource_path('views')) as $file) {
            $view = $file->getContents();
            $this->assertDoesNotMatchRegularExpression('/\son(click|submit|change|input|load|keydown|keyup)="/', $view, $file->getRelativePathname());
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*(\bsrc=|nonce=))[^>]*>/', $view, $file->getRelativePathname());
        }
    }
}
