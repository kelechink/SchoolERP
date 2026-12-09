<?php

namespace App\Http\Requests;

use App\Models\Student;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('students.manage');
    }

    public function rules(): array
    {
        /** @var Student|null $student */
        $student = $this->route('student');
        $schoolId = $this->user()->school_id;
        $sensitive = $this->user()->can('students.sensitive');

        $rules = [
            'admission_no' => ['nullable', 'string', 'max:30',
                Rule::unique('students')->where('school_id', $schoolId)->ignore($student?->id)],
            'first_name' => ['required', 'string', 'max:60'],
            'middle_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1990-01-01'],
            'address' => ['nullable', 'string', 'max:255'],
            'previous_school' => ['nullable', 'string', 'max:255'],
            'class_arm_id' => ['required', Rule::exists('class_arms', 'id')->where('school_id', $schoolId)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ];

        if ($sensitive) {
            $rules += [
                'nin' => ['nullable', 'digits:11'],
                'nlin' => ['nullable', 'string', 'max:20'],
                'medical_notes' => ['nullable', 'string', 'max:2000'],
            ];
        }

        if (! $student) {
            $rules += [
                'guardian_name' => ['required', 'string', 'max:120'],
                'guardian_phone' => ['required', 'string', function ($attr, $value, $fail) {
                    if (! Phone::isValid($value)) {
                        $fail('Enter a valid phone number, e.g. 08031234567.');
                    }
                }],
                'guardian_email' => ['nullable', 'email', 'max:150'],
                'guardian_relationship' => ['required', Rule::in(['father', 'mother', 'guardian', 'parent', 'sponsor'])],
            ];
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function studentAttributes(): array
    {
        $keys = ['admission_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'address', 'previous_school'];

        if ($this->user()->can('students.sensitive')) {
            $keys = array_merge($keys, ['nin', 'nlin', 'medical_notes']);
        }

        return $this->safe()->only($keys);
    }
}
