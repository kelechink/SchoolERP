<?php

namespace Tests\Feature\People;

use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(array $headings, array $rows): UploadedFile
    {
        $lines = [implode(',', $headings)];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $row));
        }

        return UploadedFile::fake()->createWithContent('import.csv', implode("\n", $lines)."\n");
    }

    private function studentRow(array $o = []): array
    {
        $row = array_merge([
            'admission_no' => '', 'first_name' => 'Chiamaka', 'middle_name' => '', 'last_name' => 'Okeke', 'gender' => 'F',
            'date_of_birth' => '21/03/2014', 'class' => 'JSS 1', 'arm' => 'A', 'nin' => '', 'nlin' => '', 'address' => 'Gwarinpa',
            'medical_notes' => '', 'previous_school' => '', 'guardian_name' => 'Mr. Okeke', 'guardian_phone' => '08031234567',
            'guardian_email' => '', 'guardian_relationship' => 'father', 'guardian2_name' => '', 'guardian2_phone' => '', 'guardian2_relationship' => '',
        ], $o);

        return array_values($row);
    }

    private const STUDENT_HEADINGS = ['admission_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'class', 'arm',
        'nin', 'nlin', 'address', 'medical_notes', 'previous_school', 'guardian_name', 'guardian_phone', 'guardian_email',
        'guardian_relationship', 'guardian2_name', 'guardian2_phone', 'guardian2_relationship'];

    public function test_valid_student_file_imports_and_matches_siblings_by_phone(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->post(route('imports.store', 'students'), ['file' => $this->csv(self::STUDENT_HEADINGS, [
            $this->studentRow(['admission_no' => 'OLD/001']),
            $this->studentRow(['first_name' => 'Obinna', 'gender' => 'male', 'class' => 'JSS 2', 'guardian_phone' => '+2348031234567',
                'guardian2_name' => 'Mrs. Okeke', 'guardian2_phone' => '08051234567', 'guardian2_relationship' => 'mother']),
            array_fill(0, 20, ''), // blank line is skipped
        ])])->assertRedirect(route('students.index'));

        $this->assertSame(2, Student::count());
        $this->assertSame(2, Guardian::count());
        $this->assertSame('2014-03-21', Student::where('admission_no', 'OLD/001')->first()->date_of_birth->toDateString());
        $this->assertSame('female', Student::where('admission_no', 'OLD/001')->first()->gender);
    }

    public function test_bad_rows_are_listed_and_nothing_is_saved(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->post(route('imports.store', 'students'), ['file' => $this->csv(self::STUDENT_HEADINGS, [
            $this->studentRow(),
            $this->studentRow(['class' => 'JSS 9']),
            $this->studentRow(['guardian_phone' => '12345', 'first_name' => '']),
            $this->studentRow(['date_of_birth' => 'last year']),
        ])])->assertOk()
            ->assertSee('Nothing was imported')
            ->assertSee('Class JSS 9 A does not exist')
            ->assertSee('first name field is required')
            ->assertSee('is not a date');

        $this->assertSame(0, Student::count());
        $this->assertSame(0, Guardian::count());
    }

    public function test_wrong_template_is_rejected(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->post(route('imports.store', 'students'), ['file' => $this->csv(['name', 'class'], [['A', 'B']])])
            ->assertSessionHasErrors('file');
    }

    public function test_staff_import(): void
    {
        Notification::fake();
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));
        $headings = ['staff_no', 'title', 'first_name', 'last_name', 'gender', 'phone', 'email', 'job_title', 'department',
            'employment_type', 'started_on', 'trcn_number', 'qualifications', 'role'];

        $this->post(route('imports.store', 'staff'), ['file' => $this->csv($headings, [
            ['', 'Mrs.', 'Blessing', 'Adebayo', 'female', '08061234567', 'b@school.test', 'Teacher', 'Sciences', 'full_time', '2021-09-06', '', '', 'subject_teacher'],
            ['', 'Mr.', 'Peter', 'Okoro', 'male', '', '', 'Security', 'FAC', 'full_time', '', '', '', ''],
        ])])->assertRedirect(route('staff.index'));

        $this->assertSame(2, Staff::count());
        $this->assertTrue(Staff::where('first_name', 'Blessing')->first()->user->hasRole('subject_teacher'));
        $this->assertNull(Staff::where('first_name', 'Peter')->first()->user);
        $this->assertSame('Sciences', Staff::where('first_name', 'Blessing')->first()->department->name);
        $this->assertSame('Facilities and Support', Staff::where('first_name', 'Peter')->first()->department->name);

        // Proprietor cannot be granted by import.
        $this->post(route('imports.store', 'staff'), ['file' => $this->csv($headings, [
            ['', '', 'X', 'Y', '', '', 'x@school.test', '', '', '', '', '', '', 'proprietor'],
        ])])->assertOk()->assertSee('Nothing was imported');
    }

    public function test_templates_download(): void
    {
        $school = $this->schoolWithStructure();
        $this->onSchool($school)->actingAs($this->schoolUser($school, 'admin_officer'));

        $this->get(route('imports.create', 'students'))->assertOk();
        $this->get(route('imports.template', 'students'))->assertOk()->assertDownload('students-template.xlsx');
        $this->get(route('imports.template', 'staff'))->assertOk();
        $this->get(route('imports.create', 'nope'))->assertNotFound();
    }
}
