<?php

namespace App\Services\Imports;

use App\Models\ClassArm;
use App\Models\Student;
use App\Services\People\StudentRegistrar;
use App\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class StudentImporter extends Importer
{
    /** @var Collection<string, ClassArm> "jss 1|a" => arm */
    private Collection $arms;

    /** @var array<string, true> admission numbers seen in this file */
    private array $seen = [];

    public function __construct(private StudentRegistrar $registrar)
    {
        // Match the school's own class name, or the standard stage ("JSS 1")
        // for schools that renamed their classes, so old sheets still import.
        $arms = ClassArm::with('schoolClass')->get()->toBase();
        $this->arms = $arms->filter(fn ($a) => $a->schoolClass->standard_key)
            ->keyBy(fn ($a) => strtolower($a->schoolClass->standard_key.'|'.$a->name))
            ->merge($arms->keyBy(fn ($a) => strtolower($a->schoolClass->name.'|'.$a->name)));
    }

    public function label(): string
    {
        return 'Students';
    }

    public function headings(): array
    {
        return [
            'admission_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'class', 'arm',
            'nin', 'nlin', 'address', 'medical_notes', 'previous_school',
            'guardian_name', 'guardian_phone', 'guardian_email', 'guardian_relationship',
            'guardian2_name', 'guardian2_phone', 'guardian2_relationship',
        ];
    }

    public function examples(): array
    {
        return [[
            '', 'Chiamaka', 'Grace', 'Okeke', 'female', '2014-03-21', 'JSS 1', 'A', '', '', 'Plot 4, Gwarinpa, Abuja',
            '', 'Little Angels School', 'Mr. Ifeanyi Okeke', '08031234567', 'ifeanyi@example.com', 'father',
            'Mrs. Ngozi Okeke', '08051234567', 'mother',
        ]];
    }

    protected function rules(): array
    {
        $relationships = ['father', 'mother', 'guardian', 'parent', 'sponsor'];

        return [
            'admission_no' => ['nullable', 'max:30'],
            'first_name' => ['required', 'string', 'max:60'],
            'middle_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'gender' => ['required', Rule::in(['male', 'female', 'Male', 'Female', 'M', 'F', 'm', 'f'])],
            'date_of_birth' => ['nullable'],
            'class' => ['required', 'string'],
            'arm' => ['required'],
            'nin' => ['nullable', 'digits:11'],
            'nlin' => ['nullable', 'max:20'],
            'address' => ['nullable', 'max:255'],
            'medical_notes' => ['nullable', 'max:2000'],
            'previous_school' => ['nullable', 'max:255'],
            'guardian_name' => ['required', 'max:120'],
            'guardian_phone' => ['required'],
            'guardian_email' => ['nullable', 'email'],
            'guardian_relationship' => ['nullable', Rule::in($relationships)],
            'guardian2_name' => ['nullable', 'required_with:guardian2_phone', 'max:120'],
            'guardian2_phone' => ['nullable', 'required_with:guardian2_name'],
            'guardian2_relationship' => ['nullable', Rule::in($relationships)],
        ];
    }

    protected function check(array $row, int $line): array
    {
        $errors = [];

        if (! $this->arms->has(strtolower($row['class'].'|'.$row['arm']))) {
            $errors[] = "Class {$row['class']} {$row['arm']} does not exist. Add it in Setup or fix the spelling.";
        }
        if (! Phone::isValid((string) $row['guardian_phone'])) {
            $errors[] = "Guardian phone {$row['guardian_phone']} is not a valid phone number.";
        }
        if ($row['guardian2_phone'] && ! Phone::isValid((string) $row['guardian2_phone'])) {
            $errors[] = "Second guardian phone {$row['guardian2_phone']} is not a valid phone number.";
        }
        if ($row['date_of_birth'] !== null && $this->date($row['date_of_birth']) === null) {
            $errors[] = "Date of birth {$row['date_of_birth']} is not a date (use YYYY-MM-DD or DD/MM/YYYY).";
        }
        if ($no = $row['admission_no']) {
            if (isset($this->seen[$no])) {
                $errors[] = "Admission number {$no} appears twice in this file.";
            } elseif (Student::withTrashed()->where('admission_no', $no)->exists()) {
                $errors[] = "Admission number {$no} is already used.";
            }
            $this->seen[$no] = true;
        }

        return $errors;
    }

    protected function save(array $row): void
    {
        $guardians = [[
            'name' => $row['guardian_name'], 'phone' => (string) $row['guardian_phone'],
            'email' => $row['guardian_email'], 'relationship' => $row['guardian_relationship'] ?? 'parent',
        ]];

        if ($row['guardian2_name']) {
            $guardians[] = ['name' => $row['guardian2_name'], 'phone' => (string) $row['guardian2_phone'],
                'relationship' => $row['guardian2_relationship'] ?? 'parent'];
        }

        $this->registrar->register([
            'admission_no' => $row['admission_no'] ? (string) $row['admission_no'] : null,
            'first_name' => $row['first_name'],
            'middle_name' => $row['middle_name'],
            'last_name' => $row['last_name'],
            'gender' => str_starts_with(strtolower($row['gender']), 'f') ? 'female' : 'male',
            'date_of_birth' => $this->date($row['date_of_birth']),
            'nin' => $row['nin'] ? (string) $row['nin'] : null,
            'nlin' => $row['nlin'] ? (string) $row['nlin'] : null,
            'address' => $row['address'],
            'medical_notes' => $row['medical_notes'],
            'previous_school' => $row['previous_school'],
        ], $this->arms[strtolower($row['class'].'|'.$row['arm'])], $guardians);
    }
}
