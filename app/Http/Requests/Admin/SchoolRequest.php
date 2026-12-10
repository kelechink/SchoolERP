<?php

namespace App\Http\Requests\Admin;

use App\Models\School;
use App\Models\SchoolGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SchoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isPlatformAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => strtolower(trim((string) $this->input('slug'))),
            'is_founding' => $this->boolean('is_founding'),
        ]);
    }

    public function rules(): array
    {
        /** @var School|null $school */
        $school = $this->route('school');
        $creating = $school === null;

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required', 'string', 'min:3', 'max:63', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::notIn(config('figureedu.reserved_slugs')),
                Rule::unique('schools', 'slug')->ignore($school?->id),
            ],
            'plan' => ['required', Rule::in(array_keys(config('figureedu.plans')))],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'primary_colour' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_colour' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'setup_fee_status' => ['required', Rule::in(['unpaid', 'paid', 'waived'])],
            'is_founding' => ['boolean'],
            'account_manager_id' => ['nullable', Rule::exists('users', 'id')->where('is_platform_admin', true)->whereNull('school_id')],
            'school_group_id' => ['nullable', Rule::exists('school_groups', 'id')],
            'new_group' => ['nullable', 'string', 'max:150'],
            'campus_name' => ['nullable', 'string', 'max:100'],
        ];

        if ($creating) {
            $rules += [
                'proprietor_name' => ['required', 'string', 'max:150'],
                'proprietor_email' => ['required', 'email', 'max:150'],
                'proprietor_phone' => ['nullable', 'string', 'max:32'],
            ];
        } else {
            $rules += [
                'status' => ['required', Rule::in([School::STATUS_ACTIVE, School::STATUS_READ_ONLY, School::STATUS_SUSPENDED])],
                'modules' => ['array'],
                'modules.*' => [Rule::in(array_keys(config('figureedu.modules')))],
            ];
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function schoolAttributes(): array
    {
        return $this->safe()->only([
            'name', 'slug', 'plan', 'email', 'phone', 'address', 'primary_colour',
            'secondary_colour', 'setup_fee_status', 'is_founding', 'status', 'account_manager_id',
            'school_group_id', 'campus_name',
        ]);
    }

    /** A new group typed in wins over the picked one. */
    public function groupId(): ?int
    {
        $name = trim((string) $this->validated('new_group'));

        return $name !== '' ? SchoolGroup::create(['name' => $name])->id : ($this->validated('school_group_id') ? (int) $this->validated('school_group_id') : null);
    }
}
