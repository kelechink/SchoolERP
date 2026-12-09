<?php

namespace Tests\Feature\People;

use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentTest extends TestCase
{
    use RefreshDatabase;

    private function admit(array $overrides = []): TestResponse
    {
        return $this->post(route('students.store'), array_merge([
            'first_name' => 'Chiamaka', 'last_name' => 'Okeke', 'gender' => 'female', 'date_of_birth' => '2014-03-21',
            'class_arm_id' => ClassArm::first()->id, 'nin' => '12345678901', 'medical_notes' => 'Asthma',
            'guardian_name' => 'Mr. Ifeanyi Okeke', 'guardian_phone' => '0803 123 4567', 'guardian_relationship' => 'father',
        ], $overrides));
    }

    public function test_admitting_a_student_generates_number_enrols_and_links_parent(): void
    {
        $school = $this->schoolWithStructure(attributes: ['slug' => 'greenfield']);
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->admit()->assertRedirect();

        $student = Student::first();
        $this->assertSame('GRE/'.now()->year.'/0001', $student->admission_no);
        $this->assertSame(ClassArm::first()->id, $student->currentEnrollment->class_arm_id);
        $this->assertSame('+2348031234567', $student->guardians->first()->phone);
        $this->assertTrue((bool) $student->guardians->first()->pivot->is_primary);

        // Sibling with the same parent phone (different format) shares the parent.
        $this->admit(['first_name' => 'Obinna', 'gender' => 'male', 'guardian_phone' => '+234 803 123 4567'])->assertRedirect();
        $this->assertSame(1, Guardian::count());
        $this->assertSame('GRE/'.now()->year.'/0002', Student::latest('id')->first()->admission_no);
        $this->assertCount(1, $student->siblings()->get());
    }

    public function test_nin_and_medical_notes_are_encrypted_at_rest_and_hidden_without_permission(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));
        $this->admit();
        $student = Student::first();

        $raw = DB::table('students')->where('id', $student->id)->first();
        $this->assertNotSame('12345678901', $raw->nin);
        $this->assertStringNotContainsString('Asthma', $raw->medical_notes);
        $this->assertSame('12345678901', $student->nin);

        $this->get(route('students.show', $student))->assertSee('12345678901')->assertSee('Asthma');

        $this->actingAs($this->schoolUser($school, 'bursar'))
            ->get(route('students.show', $student))->assertOk()->assertDontSee('12345678901')->assertDontSee('Asthma');
    }

    public function test_bursar_cannot_set_sensitive_fields_or_admit(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'bursar'));

        $this->admit()->assertForbidden();
        $this->assertSame(0, Student::count());
    }

    public function test_invalid_input_is_rejected(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->admit(['guardian_phone' => '123', 'nin' => '12', 'gender' => 'x'])
            ->assertSessionHasErrors(['guardian_phone', 'nin', 'gender']);
    }

    public function test_class_arm_of_another_school_is_rejected(): void
    {
        $schoolA = $this->schoolWithStructure();
        $schoolB = $this->schoolWithStructure();
        $armB = $this->inSchool($schoolB, fn () => ClassArm::first());
        $this->onSchool($schoolA)->actingAs($this->schoolUser($schoolA, 'admin_officer'));

        $this->admit(['class_arm_id' => $armB->id])->assertSessionHasErrors('class_arm_id');
    }

    public function test_edit_move_class_withdraw_and_reinstate(): void
    {
        $school = $this->schoolWithStructure(['jss']);
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));
        $this->admit();
        $student = Student::first();
        $jss2 = ClassArm::whereHas('schoolClass', fn ($q) => $q->where('name', 'JSS 2'))->first();

        $this->get(route('students.edit', $student))->assertOk();
        $this->put(route('students.update', $student), [
            'first_name' => 'Chiamaka', 'last_name' => 'Okeke-Eze', 'gender' => 'female', 'class_arm_id' => $jss2->id,
        ])->assertRedirect(route('students.show', $student));
        $this->assertSame('Okeke-Eze', $student->fresh()->last_name);
        $this->assertSame($jss2->id, $student->fresh()->currentEnrollment->class_arm_id);
        $this->assertSame(1, $student->enrollments()->count(), 'one enrolment per session');

        $this->post(route('students.leave', $student), ['status' => 'transferred', 'left_on' => now()->toDateString(), 'left_reason' => 'Relocated to Lagos'])
            ->assertRedirect();
        $this->assertSame('transferred', $student->fresh()->status);
        $this->get(route('students.index'))->assertDontSee(route('students.show', $student));
        $this->get(route('students.index', ['status' => 'transferred']))->assertSee(route('students.show', $student));

        $this->post(route('students.reinstate', $student))->assertRedirect();
        $this->assertSame('active', $student->fresh()->status);
    }

    public function test_photo_and_id_card(): void
    {
        Storage::fake('local');
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));
        $this->admit(['photo' => UploadedFile::fake()->image('me.jpg', 300, 400)]);
        $student = Student::first();

        $this->get(route('students.photo', $student))->assertOk();
        $response = $this->get(route('students.id-card', $student));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_guardians_can_be_linked_edited_and_unlinked(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));
        $this->admit();
        $student = Student::first();

        $this->post(route('students.guardians.attach', $student), ['name' => 'Mrs. Ngozi Okeke', 'phone' => '08051234567', 'relationship' => 'mother'])
            ->assertSessionHasNoErrors();
        $this->assertCount(2, $student->guardians()->get());

        $mother = Guardian::where('phone', '+2348051234567')->first();
        $this->get(route('guardians.index', ['q' => '08051234567']))->assertSee('Mrs. Ngozi Okeke');
        $this->put(route('guardians.update', $mother), ['name' => 'Mrs. Ngozi Okeke', 'phone' => '08031234567'])
            ->assertSessionHasErrors('phone'); // used by the father
        $this->put(route('guardians.update', $mother), ['name' => 'Mrs. Ngozi A. Okeke', 'phone' => '0805 123 4567', 'email' => 'ngozi@example.com'])
            ->assertRedirect(route('guardians.show', $mother));
        $this->assertSame('Mrs. Ngozi A. Okeke', $mother->fresh()->name);

        $this->delete(route('students.guardians.detach', [$student, $mother]))->assertRedirect();
        $this->assertCount(1, $student->guardians()->get());
    }
}
