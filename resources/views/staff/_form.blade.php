<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="title" label="Title" :value="$member->title" help="Mr., Mrs., Dr." />
    <x-field name="first_name" label="First name" :value="$member->first_name" required />
    <x-field name="last_name" label="Surname" :value="$member->last_name" required />
    <x-select name="gender" label="Gender" :options="['female' => 'Female', 'male' => 'Male']" :value="$member->gender" placeholder="—" />
    <x-field name="phone" label="Phone" type="tel" :value="\App\Support\Phone::local($member->phone)" />
    <x-field name="email" label="Email" type="email" :value="$member->email" />
    <x-field name="staff_no" label="Staff number" :value="$member->staff_no" help="Leave blank to generate." />
    <x-field name="job_title" label="Job title" :value="$member->job_title" />
    <x-select name="department_id" label="Department" :options="\App\Models\Department::orderBy('name')->pluck('name', 'id')->all()" :value="$member->department_id" placeholder="—" />
    <x-select name="employment_type" label="Employment" :options="\App\Models\Staff::EMPLOYMENT_TYPES" :value="$member->employment_type" />
    <x-field name="started_on" label="Start date" type="date" :value="$member->started_on?->toDateString()" />
    <x-field name="trcn_number" label="TRCN number" :value="$member->trcn_number" />
    <x-field name="qualifications" label="Qualifications" type="textarea" :value="$member->qualifications" class="sm:col-span-3" />
</div>
