<?php

namespace Tests;

use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Services\ModuleCatalogue;
use App\Services\SchoolProvisioner;
use App\Services\StandardStructure;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\URL;

abstract class TestCase extends BaseTestCase
{
    /** Create a school with its modules and default roles (no invite sent). */
    protected function createSchool(array $attributes = []): School
    {
        $school = School::factory()->create($attributes);
        $provisioner = app(SchoolProvisioner::class);
        $provisioner->syncModules($school, ModuleCatalogue::forPlan($school->plan));
        $provisioner->createDefaultRoles($school);
        app(CurrentSchool::class)->run($school, fn () => Department::createDefaults());

        return $school;
    }

    /**
     * Point requests at a school's host and make it the current school, so
     * factories stamp its id on new records.
     */
    protected function onSchool(School $school): static
    {
        URL::forceRootUrl('http://'.$school->platformHost());
        app(CurrentSchool::class)->set($school);

        return $this;
    }

    protected function onAdminHost(): static
    {
        URL::forceRootUrl('http://'.config('figureedu.admin_subdomain').'.'.config('figureedu.domain'));
        app(CurrentSchool::class)->markPlatform();

        return $this;
    }

    protected function onPlatformSite(): static
    {
        URL::forceRootUrl('http://'.config('figureedu.domain'));
        app(CurrentSchool::class)->forget();

        return $this;
    }

    /** Create a user in a school, optionally with a role. */
    protected function schoolUser(School $school, ?string $role = null, array $attributes = []): User
    {
        return app(CurrentSchool::class)->run($school, function () use ($role, $attributes) {
            $user = User::factory()->create($attributes);

            if ($role) {
                $user->assignRole($role);
            }

            return $user;
        });
    }

    protected function platformAdmin(array $attributes = []): User
    {
        $context = app(CurrentSchool::class);
        $previous = $context->get();
        $context->forget();

        $user = User::factory()->platformAdmin()->create($attributes);

        $context->set($previous);

        return $user;
    }

    /** A school with the standard structure (given sections, arm A) and a current term. */
    protected function schoolWithStructure(array $sections = ['jss'], array $attributes = []): School
    {
        $school = $this->createSchool($attributes);
        app(CurrentSchool::class)->run($school, fn () => app(StandardStructure::class)->apply($sections, ['A'], 2026));

        return $school;
    }

    /** Run a callback inside a school's context. */
    protected function inSchool(School $school, callable $callback): mixed
    {
        return app(CurrentSchool::class)->run($school, $callback);
    }
}
