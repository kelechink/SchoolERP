<?php

namespace Tests\Feature\Tenancy;

use App\Models\Activity;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Milestone 1 acceptance: a user of school A gets 404 on any school B record.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_of_school_a_gets_404_for_school_b_record_on_school_a_host(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $proprietorA = $this->schoolUser($schoolA, 'proprietor');
        $userB = $this->schoolUser($schoolB, 'admin_officer');

        $this->onSchool($schoolA)
            ->actingAs($proprietorA)
            ->get(route('users.show', $userB->ulid))
            ->assertNotFound();
    }

    public function test_user_of_school_a_cannot_use_school_b_host(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $proprietorA = $this->schoolUser($schoolA, 'proprietor');
        $userB = $this->schoolUser($schoolB);

        $this->onSchool($schoolB)
            ->actingAs($proprietorA)
            ->get(route('users.show', $userB->ulid))
            ->assertNotFound();

        $this->actingAs($proprietorA)->get(route('dashboard'))->assertNotFound();
    }

    public function test_user_can_view_records_of_own_school(): void
    {
        $school = $this->createSchool();
        $proprietor = $this->schoolUser($school, 'proprietor');
        $colleague = $this->schoolUser($school, 'bursar');

        $this->onSchool($school)
            ->actingAs($proprietor)
            ->get(route('users.show', $colleague))
            ->assertOk()
            ->assertSee($colleague->name);
    }

    public function test_user_list_shows_only_own_school(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $proprietorA = $this->schoolUser($schoolA, 'proprietor');
        $userB = $this->schoolUser($schoolB, attributes: ['name' => 'Someone From Bee']);

        $this->onSchool($schoolA)
            ->actingAs($proprietorA)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee($proprietorA->name)
            ->assertDontSee('Someone From Bee');
    }

    public function test_session_of_school_a_user_is_not_valid_on_school_b(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $userA = $this->schoolUser($schoolA, 'proprietor');

        // Session-based login on A, then the same session presented to B's host:
        // B's user provider cannot find the user, so the request is a guest.
        $this->onSchool($schoolA)->post('/login', ['email' => $userA->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($userA);

        app('auth')->forgetGuards();

        $this->onSchool($schoolB)->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_global_scope_filters_queries_and_stamps_new_records(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $userB = $this->schoolUser($schoolB);

        app(CurrentSchool::class)->run($schoolA, function () use ($schoolA, $userB) {
            $this->assertNull(User::find($userB->id));
            $this->assertSame(0, User::where('id', $userB->id)->count());

            $new = User::factory()->create();
            $this->assertSame($schoolA->id, $new->school_id);
        });
    }

    public function test_records_cannot_be_created_for_or_moved_to_another_school(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $userA = $this->schoolUser($schoolA);

        app(CurrentSchool::class)->run($schoolA, function () use ($schoolB, $userA) {
            $user = User::factory()->make();
            $user->school_id = $schoolB->id;

            try {
                $user->save();
                $this->fail('Created a record for another school.');
            } catch (\LogicException) {
                $this->assertDatabaseMissing('users', ['email' => $user->email]);
            }

            $userA->school_id = $schoolB->id;
            $this->expectException(\LogicException::class);
            $userA->save();
        });
    }

    public function test_school_id_is_not_mass_assignable(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();

        // Outside production, strict mode refuses the attempt outright;
        // in production the attribute is silently discarded.
        $this->expectException(MassAssignmentException::class);

        app(CurrentSchool::class)->run($schoolA, fn () => User::create([
            'name' => 'Test', 'email' => 'x@example.com', 'password' => 'password123', 'school_id' => $schoolB->id,
        ]));
    }

    public function test_roles_are_scoped_per_school(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $proprietorA = $this->schoolUser($schoolA, 'proprietor');

        app(CurrentSchool::class)->set($schoolA);
        $proprietorA->unsetRelation('roles');
        $this->assertTrue($proprietorA->hasRole('proprietor'));
        $this->assertTrue($proprietorA->can('users.view'));

        // The same user id carries no roles in school B's team.
        app(CurrentSchool::class)->set($schoolB);
        $proprietorA->unsetRelation('roles')->unsetRelation('permissions');
        $this->assertFalse($proprietorA->hasRole('proprietor'));
    }

    public function test_audit_log_shows_only_own_school_entries(): void
    {
        $schoolA = $this->createSchool(['name' => 'Alpha School']);
        $schoolB = $this->createSchool(['name' => 'Beta School']);
        $proprietorA = $this->schoolUser($schoolA, 'proprietor');
        $this->schoolUser($schoolB, attributes: ['name' => 'Beta Person']);

        $this->assertTrue(Activity::where('school_id', $schoolB->id)->exists());

        $this->onSchool($schoolA)
            ->actingAs($proprietorA)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertDontSee('Beta Person');
    }
}
