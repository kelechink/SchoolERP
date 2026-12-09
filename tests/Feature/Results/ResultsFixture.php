<?php

namespace Tests\Feature\Results;

use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\Results\ScoreRecorder;

/** JSS 1A with three students, Maths taught by one teacher and English by another. */
trait ResultsFixture
{
    protected School $school;

    protected Term $term;

    protected ClassArm $arm;

    protected Subject $maths;

    protected Subject $english;

    /** @var array<int, Student> */
    protected array $students;

    /** @var array<int, AssessmentComponent> ca1, ca2, exam */
    protected array $columns;

    protected User $mathsTeacher;

    protected User $englishTeacher;

    protected function buildClass(): void
    {
        $this->school = $this->schoolWithStructure();
        $this->mathsTeacher = $this->schoolUser($this->school, 'subject_teacher');
        $this->englishTeacher = $this->schoolUser($this->school, 'class_teacher');

        $this->inSchool($this->school, function () {
            $this->term = Term::current();
            $this->arm = ClassArm::whereHas('schoolClass', fn ($q) => $q->where('name', 'JSS 1'))->firstOrFail();
            $this->arm->load('schoolClass.section.components');
            $this->maths = Subject::where('name', 'Mathematics')->firstOrFail();
            $this->english = Subject::where('name', 'English Studies')->firstOrFail();
            $this->columns = $this->arm->schoolClass->section->components->sortBy('sort')->values()->all();

            $mathsStaff = $this->staffFor($this->mathsTeacher, 'M');
            $englishStaff = $this->staffFor($this->englishTeacher, 'E');
            TeacherAssignment::create(['staff_id' => $mathsStaff->id, 'subject_id' => $this->maths->id, 'class_arm_id' => $this->arm->id]);
            TeacherAssignment::create(['staff_id' => $englishStaff->id, 'subject_id' => $this->english->id, 'class_arm_id' => $this->arm->id]);
            $this->arm->update(['class_teacher_id' => $englishStaff->id]);

            foreach (['Ada', 'Bayo', 'Chidi'] as $i => $name) {
                $student = Student::create(['admission_no' => 'A'.$i, 'first_name' => $name, 'last_name' => 'Test', 'gender' => 'female', 'status' => 'active']);
                $student->enrollIn($this->arm, $this->term->academicSession);
                $this->students[] = $student;
            }
        });
    }

    private function staffFor(User $user, string $no): Staff
    {
        $staff = Staff::create(['staff_no' => 'S'.$no, 'first_name' => $no, 'last_name' => 'Teacher']);
        $staff->user()->associate($user)->save();

        return $staff;
    }

    /** Enter full scores (ca1, ca2, exam) for a student and subject directly. */
    protected function enter(User $user, Subject $subject, Student $student, array $values): void
    {
        $this->inSchool($this->school, function () use ($user, $subject, $student, $values) {
            foreach ($values as $i => $v) {
                app(ScoreRecorder::class)
                    ->record($user, $this->term, $this->arm, $subject, $student, $this->columns[$i], $v);
            }
        });
    }
}
