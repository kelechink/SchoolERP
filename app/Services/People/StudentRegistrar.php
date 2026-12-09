<?php

namespace App\Services\People;

use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Creates a student with an admission number, enrols them in an arm for the
 * current session and links guardians. Guardians are matched by phone number
 * so siblings share one parent record (and later one parent login).
 */
class StudentRegistrar
{
    public function __construct(private NumberGenerator $numbers) {}

    /**
     * @param  array<string, mixed>  $student
     * @param  list<array{name: string, phone: string, email?: ?string, relationship?: ?string}>  $guardians
     */
    public function register(array $student, ClassArm $arm, array $guardians = [], ?AcademicSession $session = null): Student
    {
        return DB::transaction(function () use ($student, $arm, $guardians, $session) {
            $student['admission_no'] = ($student['admission_no'] ?? null) ?: $this->numbers->admissionNo();
            $student['admitted_on'] ??= now()->toDateString();
            $student['status'] ??= 'active';

            $model = Student::create($student);
            $model->enrollIn($arm, $session ?? AcademicSession::current());

            foreach (array_values($guardians) as $i => $g) {
                $this->linkGuardian($model, $g, $i === 0);
            }

            return $model;
        });
    }

    /** @param  array{name: string, phone: string, email?: ?string, relationship?: ?string}  $g */
    public function linkGuardian(Student $student, array $g, bool $primary = false): Guardian
    {
        $guardian = Guardian::findOrCreateByPhone($g['phone'], [
            'name' => $g['name'],
            'email' => $g['email'] ?? null,
        ]);

        // Fill an email the record did not have yet; never overwrite.
        if (! $guardian->email && ! empty($g['email'])) {
            $guardian->update(['email' => $g['email']]);
        }

        $student->attachGuardian($guardian, $g['relationship'] ?? 'parent', $primary);

        return $guardian;
    }
}
