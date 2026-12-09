<?php

namespace Tests\Feature\Setup;

use App\Models\AcademicSession;
use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\GradingScale;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SetupWizardTest extends TestCase
{
    use RefreshDatabase;

    public function test_standard_structure_is_created_from_the_wizard(): void
    {
        $school = $this->createSchool();
        $proprietor = $this->schoolUser($school, 'proprietor');

        $this->onSchool($school)->actingAs($proprietor)
            ->post(route('setup.standard'), ['sections' => ['primary', 'jss', 'sss'], 'arms' => 'A, B', 'start_year' => 2026])
            ->assertRedirect(route('setup.index'));

        $this->assertSame('2026/2027', AcademicSession::current()->name);
        $this->assertSame(3, Term::count());
        $this->assertNotNull(Term::current());
        $this->assertSame(12, SchoolClass::count());
        $this->assertSame(24, ClassArm::count());
        $this->assertTrue(SchoolClass::where('name', 'SSS 3')->first()->is_final);
        $this->assertSame('JSS1', SchoolClass::where('name', 'JSS 1')->first()->national_code);

        $sss = Section::where('code', 'sss')->first();
        $this->assertSame('WAEC (A1–F9)', $sss->gradingScale->name);
        $this->assertSame(100, $sss->components()->sum('max_score'));
        $this->assertSame('A1', $sss->gradingScale->gradeFor(80)['grade']);
        $this->assertSame('F9', $sss->gradingScale->gradeFor(39.5)['grade']);
        $this->assertSame('C4', $sss->gradingScale->gradeFor(64.99)['grade']);

        $jss1 = SchoolClass::where('name', 'JSS 1')->first();
        $this->assertTrue($jss1->subjects->contains('name', 'Mathematics'));
        $this->assertTrue((bool) $jss1->subjects->firstWhere('name', 'French')->pivot->is_optional);

        $this->get(route('setup.index'))->assertOk()->assertSee('Getting started');
        foreach (['setup.sessions', 'setup.sections', 'setup.classes', 'setup.subjects', 'setup.branding'] as $page) {
            $this->get(route($page))->assertOk();
        }
    }

    public function test_ca_and_exam_columns_must_add_up_to_100(): void
    {
        $school = $this->schoolWithStructure();
        $user = $this->schoolUser($school, 'principal');
        $section = $this->inSchool($school, fn () => Section::first());

        $this->onSchool($school)->actingAs($user)
            ->put(route('setup.sections.update', $section), [
                'name' => 'Junior Secondary',
                'components' => [['name' => 'CA', 'max_score' => 30], ['name' => 'Exam', 'max_score' => 60]],
            ])->assertSessionHasErrors('components');

        $this->put(route('setup.sections.update', $section), [
            'name' => 'Junior Secondary',
            'components' => [['name' => 'Test 1', 'max_score' => 15], ['name' => 'Test 2', 'max_score' => 15], ['name' => 'Project', 'max_score' => 10], ['name' => 'Exam', 'max_score' => 60]],
            'exam_index' => 3,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Test 1', 'Test 2', 'Project', 'Exam'], AssessmentComponent::orderBy('sort')->pluck('name')->all());
        $this->assertTrue(AssessmentComponent::where('name', 'Exam')->first()->is_exam);
    }

    public function test_grade_bands_must_cover_0_to_100_without_overlaps(): void
    {
        $school = $this->schoolWithStructure();
        $user = $this->schoolUser($school, 'proprietor');
        $scale = $this->inSchool($school, fn () => GradingScale::first());
        $this->onSchool($school)->actingAs($user);

        $this->put(route('setup.scales.update', $scale), ['bands' => [
            ['grade' => 'P', 'min_score' => 50, 'max_score' => 100], ['grade' => 'F', 'min_score' => 0, 'max_score' => 55],
        ]])->assertSessionHasErrors('bands');

        $this->put(route('setup.scales.update', $scale), ['bands' => [
            ['grade' => 'P', 'min_score' => 50, 'max_score' => 100, 'remark' => 'Pass'], ['grade' => 'F', 'min_score' => 0, 'max_score' => 49.99, 'remark' => 'Fail'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame('P', $scale->fresh()->gradeFor(50)['grade']);
        $this->assertSame('F', $scale->fresh()->gradeFor(49.995)['grade']);
    }

    public function test_classes_arms_and_teacher_assignments(): void
    {
        $school = $this->schoolWithStructure();
        $user = $this->schoolUser($school, 'admin_officer');
        $this->onSchool($school)->actingAs($user);
        $class = SchoolClass::where('name', 'JSS 1')->first();
        $teacher = Staff::create(['staff_no' => 'T1', 'first_name' => 'Ade', 'last_name' => 'Ola']);

        $this->post(route('setup.arms.store', $class), ['name' => 'B'])->assertSessionHasNoErrors();
        $this->post(route('setup.arms.store', $class), ['name' => 'B'])->assertSessionHasErrors('name');
        $arm = ClassArm::where('name', 'B')->first();

        $this->put(route('setup.arms.update', $arm), ['class_teacher_id' => $teacher->id])->assertSessionHasNoErrors();
        $this->assertSame($teacher->id, $arm->fresh()->class_teacher_id);

        $math = Subject::where('name', 'Mathematics')->first();
        $this->get(route('setup.arms.teachers', $arm))->assertOk()->assertSee('Mathematics');
        $this->put(route('setup.arms.teachers.update', $arm), ['teachers' => [$math->id => $teacher->id]])->assertSessionHasNoErrors();
        $this->assertTrue(TeacherAssignment::where(['class_arm_id' => $arm->id, 'subject_id' => $math->id, 'staff_id' => $teacher->id])->exists());

        // A subject not offered in the class cannot be assigned.
        $further = Subject::create(['name' => 'Further Mathematics']);
        $this->put(route('setup.arms.teachers.update', $arm), ['teachers' => [$further->id => $teacher->id]])->assertStatus(422);
    }

    public function test_staff_of_another_school_cannot_be_class_teacher(): void
    {
        $schoolA = $this->schoolWithStructure();
        $schoolB = $this->schoolWithStructure();
        $otherTeacher = $this->inSchool($schoolB, fn () => Staff::create(['staff_no' => 'X', 'first_name' => 'B', 'last_name' => 'B']));
        $user = $this->schoolUser($schoolA, 'proprietor');
        $arm = $this->inSchool($schoolA, fn () => ClassArm::first());

        $this->onSchool($schoolA)->actingAs($user)
            ->put(route('setup.arms.update', $arm), ['class_teacher_id' => $otherTeacher->id])
            ->assertSessionHasErrors('class_teacher_id');
    }

    public function test_branding_and_rules(): void
    {
        Storage::fake('local');
        $school = $this->schoolWithStructure();
        $proprietor = $this->schoolUser($school, 'proprietor');
        $admin = $this->schoolUser($school, 'admin_officer');
        $payload = [
            'primary_colour' => '#112233', 'secondary_colour' => '#445566', 'admission_prefix' => 'GHS',
            'positions_enabled' => '0', 'result_publishers' => ['principal'], 'fee_clearance_rule' => 'none',
        ];

        $this->onSchool($school)->actingAs($admin)->post(route('setup.branding.update'), $payload + [
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ])->assertSessionHasNoErrors();
        $school->refresh();
        $this->assertSame('#112233', $school->primary_colour);
        $this->assertTrue($school->setting('positions_enabled'), 'admin officer cannot change rules');
        Storage::disk('local')->assertExists($school->logo_path);
        $this->assertStringStartsWith('schools/'.$school->id.'/', $school->logo_path);
        $this->get(route('school.logo'))->assertOk();

        $this->actingAs($proprietor)->post(route('setup.branding.update'), $payload)->assertSessionHasNoErrors();
        $school->refresh();
        $this->assertFalse($school->setting('positions_enabled'));
        $this->assertSame('none', $school->setting('fee_clearance_rule'));
        $this->assertSame('GHS', $school->setting('admission_prefix'));
    }

    public function test_teachers_and_parents_cannot_open_setup(): void
    {
        $school = $this->schoolWithStructure();

        foreach (['subject_teacher', 'class_teacher', 'bursar', 'parent'] as $role) {
            $this->onSchool($school)->actingAs($this->schoolUser($school, $role))
                ->get(route('setup.index'))->assertForbidden();
        }
    }
}
