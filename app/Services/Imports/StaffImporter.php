<?php

namespace App\Services\Imports;

use App\Http\Controllers\StaffController;
use App\Models\Department;
use App\Models\Staff;
use App\Services\People\StaffRegistrar;
use App\Support\Phone;
use Illuminate\Validation\Rule;

class StaffImporter extends Importer
{
    private array $seen = [];

    public function __construct(private StaffRegistrar $registrar) {}

    public function label(): string
    {
        return 'Staff';
    }

    public function headings(): array
    {
        return ['staff_no', 'title', 'first_name', 'last_name', 'gender', 'phone', 'email', 'job_title',
            'department', 'employment_type', 'started_on', 'trcn_number', 'qualifications', 'role'];
    }

    public function examples(): array
    {
        return [['', 'Mrs.', 'Blessing', 'Adebayo', 'female', '08061234567', 'blessing@school.test', 'Mathematics Teacher',
            'Sciences', 'full_time', '2021-09-06', 'TRCN/123456', 'B.Sc (Ed) Mathematics', 'subject_teacher']];
    }

    protected function rules(): array
    {
        return [
            'staff_no' => ['nullable', 'max:30'],
            'title' => ['nullable', 'max:20'],
            'first_name' => ['required', 'max:60'],
            'last_name' => ['required', 'max:60'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'Male', 'Female'])],
            'phone' => ['nullable'],
            'email' => ['nullable', 'email', 'required_with:role'],
            'job_title' => ['nullable', 'max:80'],
            'department' => ['nullable', 'max:60'],
            'employment_type' => ['nullable', Rule::in(array_keys(Staff::EMPLOYMENT_TYPES))],
            'started_on' => ['nullable'],
            'trcn_number' => ['nullable', 'max:40'],
            'qualifications' => ['nullable', 'max:1000'],
            'role' => ['nullable', Rule::in(array_diff(StaffController::STAFF_ROLES, ['proprietor']))],
        ];
    }

    protected function check(array $row, int $line): array
    {
        $errors = [];

        if ($row['department'] && ! $this->departmentId($row['department'])) {
            $errors[] = "Department {$row['department']} does not exist. Add it under Staff > Departments first.";
        }
        if ($row['phone'] && ! Phone::isValid((string) $row['phone'])) {
            $errors[] = "Phone {$row['phone']} is not a valid phone number.";
        }
        if ($row['started_on'] !== null && $this->date($row['started_on']) === null) {
            $errors[] = "Start date {$row['started_on']} is not a date.";
        }
        if ($no = $row['staff_no']) {
            if (isset($this->seen[$no]) || Staff::withTrashed()->where('staff_no', $no)->exists()) {
                $errors[] = "Staff number {$no} is already used.";
            }
            $this->seen[$no] = true;
        }

        return $errors;
    }

    protected function save(array $row): void
    {
        $this->registrar->register([
            'staff_no' => $row['staff_no'],
            'title' => $row['title'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'gender' => $row['gender'] ? strtolower($row['gender']) : null,
            'phone' => $row['phone'] ? (string) $row['phone'] : null,
            'email' => $row['email'] ? strtolower($row['email']) : null,
            'job_title' => $row['job_title'],
            'department_id' => $row['department'] ? $this->departmentId($row['department']) : null,
            'employment_type' => $row['employment_type'] ?? 'full_time',
            'started_on' => $this->date($row['started_on']),
            'trcn_number' => $row['trcn_number'],
            'qualifications' => $row['qualifications'],
        ], $row['role'] ? [$row['role']] : []);
    }

    /** A department by name or code, any case. */
    private function departmentId(string $value): ?int
    {
        $value = strtolower(trim($value));

        return Department::whereRaw('lower(name) = ?', [$value])->orWhereRaw('lower(code) = ?', [$value])->value('id');
    }
}
