<?php

namespace Tests\Feature\People;

use App\Models\Staff;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_be_added_with_a_login_and_invite(): void
    {
        Notification::fake();
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->post(route('staff.store'), [
            'title' => 'Mrs.', 'first_name' => 'Blessing', 'last_name' => 'Adebayo', 'email' => 'Blessing@School.test',
            'phone' => '08061234567', 'employment_type' => 'full_time', 'trcn_number' => 'TRCN/1', 'roles' => ['subject_teacher'],
        ])->assertRedirect();

        $staff = Staff::first();
        $this->assertSame('STF/0001', $staff->staff_no);
        $this->assertSame('+2348061234567', $staff->phone);
        $this->assertTrue($staff->user->hasRole('subject_teacher'));
        $this->assertSame('blessing@school.test', $staff->user->email);
        Notification::assertSentTo($staff->user, ResetPassword::class);
    }

    public function test_login_needs_an_email(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->post(route('staff.store'), ['first_name' => 'A', 'last_name' => 'B', 'employment_type' => 'full_time', 'roles' => ['bursar']])
            ->assertSessionHasErrors('email');
    }

    public function test_only_a_proprietor_can_grant_proprietor(): void
    {
        Notification::fake();
        $school = $this->schoolWithStructure();
        $staff = $this->inSchool($school, fn () => Staff::create(['staff_no' => 'S1', 'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@b.test']));

        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'))
            ->put(route('staff.login', $staff), ['roles' => ['proprietor']])->assertForbidden();

        $this->actingAs($this->schoolUser($school, 'proprietor'))
            ->put(route('staff.login', $staff), ['roles' => ['proprietor', 'subject_teacher']])->assertRedirect();
        $this->assertTrue($staff->fresh()->user->hasRole('proprietor'));
    }

    public function test_exit_disables_the_login_and_signs_them_out(): void
    {
        Notification::fake();
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'proprietor'));
        $this->post(route('staff.store'), ['first_name' => 'Ade', 'last_name' => 'Ola', 'email' => 'ade@school.test',
            'employment_type' => 'full_time', 'roles' => ['subject_teacher']]);
        $staff = Staff::first();
        $teacher = $staff->user;

        $this->post(route('staff.exit', $staff), ['exited_on' => now()->toDateString(), 'reason' => 'Resigned'])->assertRedirect();
        $this->assertSame('exited', $staff->fresh()->status);
        $this->assertFalse($teacher->fresh()->is_active);

        // Their next request is signed out.
        $this->actingAs($teacher->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        // And they cannot sign in again.
        $teacher->forceFill(['password' => 'a-known-password'])->save();
        $this->post('/login', ['email' => 'ade@school.test', 'password' => 'a-known-password']);
        $this->assertGuest();
    }

    public function test_staff_pages_render(): void
    {
        $school = $this->schoolWithStructure();
        $staff = $this->inSchool($school, fn () => Staff::create(['staff_no' => 'S1', 'first_name' => 'Ade', 'last_name' => 'Ola']));
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'proprietor'));

        $this->get(route('staff.index'))->assertOk()->assertSee('Ade Ola');
        $this->get(route('staff.create'))->assertOk();
        $this->get(route('staff.show', $staff))->assertOk();
        $this->get(route('staff.edit', $staff))->assertOk();
        $this->put(route('staff.update', $staff), ['first_name' => 'Adewale', 'last_name' => 'Ola', 'employment_type' => 'contract'])
            ->assertRedirect();
        $this->assertSame('Adewale', $staff->fresh()->first_name);
    }

    public function test_teachers_cannot_manage_staff(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'subject_teacher'))
            ->get(route('staff.index'))->assertForbidden();
    }
}
