<div class="grid gap-4 sm:grid-cols-3">
    <x-field name="first_name" label="First name" :value="$student->first_name" required />
    <x-field name="middle_name" label="Middle name" :value="$student->middle_name" />
    <x-field name="last_name" label="Surname" :value="$student->last_name" required />
    <x-select name="gender" label="Gender" :options="['female' => 'Female', 'male' => 'Male']" :value="$student->gender" placeholder="Choose" />
    <x-field name="date_of_birth" label="Date of birth" type="date" :value="$student->date_of_birth?->toDateString()" />
    <x-select name="class_arm_id" label="Class" :options="$arms" :value="$student->currentEnrollment?->class_arm_id" placeholder="Choose" />
    <x-field name="admission_no" label="Admission number" :value="$student->admission_no" help="Leave blank to generate one." />
    <x-field name="previous_school" label="Previous school" :value="$student->previous_school" class="sm:col-span-2" />
    <x-field name="address" label="Home address" :value="$student->address" class="sm:col-span-3" />
    <div class="sm:col-span-3">
        <x-input-label for="photo" value="Photo (optional, under 1 MB)" />
        <input id="photo" name="photo" type="file" accept="image/*" class="mt-1 text-sm">
        <x-input-error :messages="$errors->get('photo')" class="mt-1" />
    </div>
    @can('students.sensitive')
        <x-field name="nin" label="NIN" :value="$student->nin" inputmode="numeric" help="11 digits. Stored encrypted." />
        <x-field name="nlin" label="NLIN" :value="$student->nlin" help="Learner identification number. Stored encrypted." />
        <x-field name="medical_notes" label="Medical notes" type="textarea" :value="$student->medical_notes" class="sm:col-span-3" help="Allergies, conditions. Stored encrypted; never sent to the AI assistant." />
    @endcan
</div>
