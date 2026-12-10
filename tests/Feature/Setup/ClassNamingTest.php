<?php

namespace Tests\Feature\Setup;

use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\SchoolClass;
use App\Models\Score;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassNamingTest extends TestCase
{
    use RefreshDatabase;

    public function test_wizard_uses_the_school_naming_style_and_formula(): void
    {
        $school = $this->createSchool();
        $proprietor = $this->schoolUser($school, 'proprietor');

        $this->onSchool($school)->actingAs($proprietor)
            ->post(route('setup.standard'), ['sections' => ['primary', 'jss', 'sss'], 'arms' => 'A', 'start_year' => 2026,
                'naming' => 'british', 'formula' => 'ca3x10'])
            ->assertRedirect();

        $this->inSchool($school, function () {
            $this->assertTrue(SchoolClass::where('name', 'Year 7')->exists());
            $this->assertFalse(SchoolClass::where('name', 'JSS 1')->exists());
            $year12 = SchoolClass::where('name', 'Year 12')->first();
            $this->assertTrue($year12->is_final);
            $this->assertSame('SSS 3', $year12->standard_key);
            $this->assertSame('JSS1', SchoolClass::where('name', 'Year 7')->first()->national_code);

            $jss = Section::where('code', 'jss')->first();
            $this->assertSame(['1st CA', '2nd CA', '3rd CA', 'Exam'], $jss->components()->orderBy('sort')->pluck('name')->all());
            $this->assertSame(70, (int) $jss->components()->where('is_exam', true)->value('max_score'));
        });
    }

    public function test_classes_can_be_renamed_one_by_one_or_all_at_once(): void
    {
        $school = $this->schoolWithStructure(['primary', 'jss']);
        $admin = $this->schoolUser($school, 'proprietor');
        $jss1 = $this->inSchool($school, fn () => SchoolClass::where('name', 'JSS 1')->first());

        $this->onSchool($school)->actingAs($admin)
            ->post(route('setup.classes.naming'), ['style' => 'basic'])->assertSessionHas('status');
        $this->assertSame('Basic 7', $jss1->fresh()->name);
        $this->assertSame('Basic 1', $this->inSchool($school, fn () => SchoolClass::where('standard_key', 'Primary 1')->value('name')));

        $this->put(route('setup.classes.update', $jss1), ['name' => 'Emerald', 'national_code' => 'JSS1'])->assertSessionHas('status');
        $this->assertSame('Emerald', $jss1->fresh()->name);
        $this->get(route('setup.classes'))->assertOk()->assertSee('Emerald')->assertSee('(JSS 1)', false);

        // Switching back restores standard names, and names stay unique.
        $this->post(route('setup.classes.naming'), ['style' => 'nigerian']);
        $this->assertSame('JSS 1', $jss1->fresh()->name);

        $this->put(route('setup.classes.update', $jss1), ['name' => 'JSS 2'])->assertSessionHasErrors('name');
    }

    public function test_columns_with_scores_keep_their_maximum(): void
    {
        $school = $this->schoolWithStructure(['jss']);
        $admin = $this->schoolUser($school, 'proprietor');

        [$section, $ca1] = $this->inSchool($school, function () {
            $section = Section::where('code', 'jss')->first();
            $ca1 = $section->components()->orderBy('sort')->first();
            $student = Student::create(['admission_no' => 'T1', 'first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female']);
            Score::create(['student_id' => $student->id, 'subject_id' => Subject::first()->id, 'term_id' => Term::current()->id,
                'assessment_component_id' => $ca1->id, 'value' => 15, 'class_arm_id' => ClassArm::first()->id]);

            return [$section, $ca1];
        });

        $put = fn (array $rows) => $this->onSchool($school)->actingAs($admin)->put(route('setup.sections.update', $section), [
            'name' => $section->name, 'components' => $rows, 'exam_index' => count($rows) - 1,
        ]);

        $put([['name' => '1st CA', 'max_score' => 10], ['name' => '2nd CA', 'max_score' => 20], ['name' => '3rd CA', 'max_score' => 10], ['name' => 'Exam', 'max_score' => 60]])
            ->assertSessionHasErrors('components');
        $this->assertSame(20, (int) $ca1->fresh()->max_score);

        // Renaming a used column and reshaping the unused ones is fine.
        $put([['name' => 'First test', 'max_score' => 20], ['name' => '2nd CA', 'max_score' => 10], ['name' => 'Project', 'max_score' => 10], ['name' => 'Exam', 'max_score' => 60]])
            ->assertSessionHasNoErrors();
        $this->assertSame('First test', $ca1->fresh()->name);
        $this->assertSame(4, $this->inSchool($school, fn () => AssessmentComponent::where('section_id', $section->id)->count()));
    }
}
