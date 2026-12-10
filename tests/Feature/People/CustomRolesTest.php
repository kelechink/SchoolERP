<?php

namespace Tests\Feature\People;

use App\Models\School;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomRolesTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->schoolWithStructure(['jss']);
    }

    public function test_the_proprietor_creates_a_role_gives_it_to_staff_and_it_works(): void
    {
        $owner = $this->schoolUser($this->school, 'proprietor');
        $this->onSchool($this->school)->actingAs($owner)->get(route('roles.index'))->assertOk()->assertSee('New role');
        $this->get(route('roles.create'))->assertOk()->assertDontSee('Download all the school', false);

        // Owner-only permissions cannot be handed out.
        $this->post(route('roles.store'), ['label' => 'Exams officer', 'permissions' => ['results.review', 'data.export']])->assertSessionHasErrors('permissions.1');
        $this->post(route('roles.store'), ['label' => 'Exams officer', 'permissions' => ['results.review', 'reports.print', 'students.view']])->assertRedirect(route('roles.index'));
        $this->post(route('roles.store'), ['label' => 'Exams Officer'])->assertSessionHasErrors('label');

        $staff = $this->inSchool($this->school, fn () => Staff::create(['staff_no' => 'S1', 'first_name' => 'Ngozi', 'last_name' => 'Exams', 'email' => 'ngozi@school.test']));
        $this->get(route('staff.show', $staff))->assertSee('Exams officer');
        $this->put(route('staff.login', $staff), ['roles' => ['custom_exams_officer']])->assertRedirect();
        $ngozi = $staff->fresh()->user;
        $this->get(route('staff.index'))->assertSee('Exams officer');

        $this->actingAs($ngozi)->get(route('students.index'))->assertOk();
        $this->get(route('fees.invoices'))->assertForbidden();

        // Changing the role changes what they can do; deleting needs nobody to hold it.
        $this->actingAs($owner)->put(route('roles.update', 'custom_exams_officer'), ['label' => 'Exams officer', 'permissions' => ['students.view', 'fees.view']])->assertRedirect();
        $this->actingAs($ngozi->fresh())->get(route('fees.invoices'))->assertOk();
        $this->actingAs($owner)->delete(route('roles.destroy', 'custom_exams_officer'))->assertSessionHasErrors('role');
        $this->assertDatabaseHas('activity_log', ['event' => 'role_changed']);
    }

    public function test_built_in_roles_can_be_changed_reset_and_survive_updates_but_the_proprietor_role_is_fixed(): void
    {
        $owner = $this->schoolUser($this->school, 'proprietor');
        $teacher = $this->schoolUser($this->school, 'class_teacher');
        $this->onSchool($this->school)->actingAs($owner);
        $this->get(route('roles.edit', 'proprietor'))->assertForbidden();
        $this->get(route('roles.edit', 'parent'))->assertForbidden();

        $this->get(route('roles.edit', 'class_teacher'))->assertOk()->assertSee('built-in role');
        $this->put(route('roles.update', 'class_teacher'), ['permissions' => ['results.enter', 'results.class_teacher', 'students.view', 'fees.view']])->assertRedirect();
        $this->get(route('roles.index'))->assertSee('changed');
        $this->actingAs($teacher)->get(route('fees.invoices'))->assertOk();

        $this->artisan('figureedu:sync-roles')->assertSuccessful(); // an update keeps the school's change
        $this->assertTrue($this->inSchool($this->school, fn () => Role::where('name', 'class_teacher')->first()->hasPermissionTo('fees.view')));

        $this->actingAs($owner)->post(route('roles.reset', 'class_teacher'))->assertRedirect();
        $this->actingAs($teacher)->get(route('fees.invoices'))->assertForbidden();

        // Only the proprietor manages roles.
        $this->actingAs($this->schoolUser($this->school, 'principal'))->get(route('roles.create'))->assertForbidden();
    }

    public function test_one_schools_roles_are_invisible_to_another(): void
    {
        $other = $this->schoolWithStructure(['jss']);
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'proprietor'))
            ->post(route('roles.store'), ['label' => 'Head of nursery', 'permissions' => ['students.view']]);
        $this->get(route('roles.index'))->assertSee('Head of nursery'); // also clears the flash message
        $this->onSchool($other)->actingAs($this->schoolUser($other, 'proprietor'))->get(route('roles.index'))->assertDontSee('Head of nursery');
        $this->get(route('roles.edit', 'custom_head_of_nursery'))->assertNotFound();
    }
}
