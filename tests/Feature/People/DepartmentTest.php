<?php

namespace Tests\Feature\People;

use App\Models\Department;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_schools_start_with_default_departments_including_finance(): void
    {
        $school = $this->createSchool();
        $this->inSchool($school, function () {
            $this->assertSame(count(Department::DEFAULTS), Department::count());
            $this->assertSame('finance', Department::where('name', 'Finance')->value('kind'));
        });
    }

    public function test_staff_are_moved_into_a_department_and_a_head_is_chosen(): void
    {
        $school = $this->createSchool();
        [$finance, $a, $b] = $this->inSchool($school, fn () => [
            Department::where('name', 'Finance')->first(),
            Staff::create(['staff_no' => 'S1', 'first_name' => 'Chinedu', 'last_name' => 'Okonkwo']),
            Staff::create(['staff_no' => 'S2', 'first_name' => 'Bisi', 'last_name' => 'Adewale']),
        ]);
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'proprietor'));

        $this->post(route('departments.members', $finance), ['staff' => [$a->id, $b->id]])->assertRedirect();
        $this->put(route('departments.update', $finance), ['name' => 'Finance', 'kind' => 'finance', 'head_staff_id' => $a->id])->assertRedirect();

        $this->get(route('departments.show', $finance))->assertOk()->assertSee('Chinedu Okonkwo')->assertSee('Bisi Adewale')->assertSee('Head');
        $this->get(route('departments.index'))->assertOk()->assertSee('Head: Chinedu Okonkwo');
        $this->get(route('staff.index', ['department' => $finance->ulid]))->assertOk()->assertSee('Bisi')->assertSee('Finance');

        // A department with staff cannot be removed.
        $this->delete(route('departments.destroy', $finance))->assertStatus(422);
    }

    public function test_choosing_a_head_from_another_department_moves_them(): void
    {
        $school = $this->createSchool();
        [$finance, $s] = $this->inSchool($school, fn () => [
            Department::where('name', 'Finance')->first(),
            Staff::create(['staff_no' => 'S1', 'first_name' => 'Ada', 'last_name' => 'Obi', 'department_id' => Department::where('name', 'Sciences')->value('id')]),
        ]);
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'))
            ->put(route('departments.update', $finance), ['name' => 'Finance', 'kind' => 'finance', 'head_staff_id' => $s->id]);

        $this->assertSame($finance->id, $this->inSchool($school, fn () => $s->fresh()->department_id));
    }

    public function test_teachers_can_see_but_not_change_departments(): void
    {
        $school = $this->createSchool();
        $finance = $this->inSchool($school, fn () => Department::where('name', 'Finance')->first());
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'bursar'));

        $this->get(route('departments.index'))->assertOk();
        $this->put(route('departments.update', $finance), ['name' => 'X', 'kind' => 'finance'])->assertForbidden();
        $this->post(route('departments.store'), ['name' => 'X', 'kind' => 'academic'])->assertForbidden();
    }

    public function test_roles_page_lists_finance_roles_and_what_they_can_do(): void
    {
        $school = $this->createSchool();
        $this->schoolUser($school, 'cashier', ['name' => 'Zainab Musa']);
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'proprietor'))
            ->get(route('roles.index'))->assertOk()
            ->assertSee('Finance manager')->assertSee('Accountant')->assertSee('Cashier')
            ->assertSee('Record cash, transfer and POS payments')->assertSee('Zainab Musa');
    }

    public function test_finance_roles_have_the_right_access(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school);

        $cashier = $this->schoolUser($school, 'cashier');
        $this->assertTrue($cashier->can('payments.record'));
        $this->assertFalse($cashier->can('payments.approve'));
        $this->assertFalse($cashier->can('fees.manage'));
        $this->actingAs($cashier)->get(route('fees.payments'))->assertOk();
        $this->actingAs($cashier)->get(route('fees.structure'))->assertForbidden();

        $accountant = $this->schoolUser($school, 'accountant');
        $this->assertTrue($accountant->can('fees.manage'));
        $this->assertFalse($accountant->can('payments.approve'));

        $manager = $this->schoolUser($school, 'finance_manager');
        $this->assertTrue($manager->can('payments.approve'));
        $this->assertFalse($manager->can('results.enter'));
        $this->actingAs($manager)->get(route('results.home'))->assertForbidden();
    }

    public function test_staff_form_saves_the_department(): void
    {
        $school = $this->createSchool();
        $finance = $this->inSchool($school, fn () => Department::where('name', 'Finance')->first());
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'))
            ->post(route('staff.store'), ['first_name' => 'Bisi', 'last_name' => 'Adewale', 'employment_type' => 'full_time', 'department_id' => $finance->id])
            ->assertRedirect();

        $this->assertSame('Finance', $this->inSchool($school, fn () => Staff::sole()->department->name));
    }
}
