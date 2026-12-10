<x-guest-layout>
    <x-slot name="title">Apply for admission</x-slot>
    <x-slot name="width">sm:max-w-2xl</x-slot>
    <h1 class="text-lg font-semibold">Apply for admission</h1>
    @if (! $open)
        <p class="mt-3 text-sm text-gray-700">Applications are closed at the moment. Please call the school on {{ \App\Support\Phone::local($currentSchool->phone) }}.</p>
    @else
        @if ($intro)<p class="mt-2 whitespace-pre-line text-sm text-gray-700">{{ $intro }}</p>@endif
        @if ($currentSchool->hasModule('enquiries'))<p class="mt-2 text-sm text-gray-600">Not ready to apply yet? <a class="text-indigo-700 underline" href="{{ route('enquire.create') }}">Leave your number</a> and we will get in touch.</p>@endif
        @if ($fee)<p class="mt-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800">The application form fee is {{ \App\Support\Money::format($fee) }}. You can pay it online once you submit, or at the school.</p>@endif
        <x-flash />
        <form method="POST" action="{{ route('apply.store') }}" enctype="multipart/form-data" class="mt-4 space-y-6">@csrf
            <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
            <fieldset class="space-y-3">
                <legend class="font-medium text-gray-900">The child</legend>
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-field name="first_name" label="First name" required />
                    <x-field name="last_name" label="Surname" required />
                    <x-field name="other_names" label="Other names" />
                    <x-select name="gender" label="Sex" :options="['female' => 'Female', 'male' => 'Male']" placeholder="Choose…" required />
                    <x-field name="date_of_birth" label="Date of birth" type="date" required />
                    <x-select name="school_class_id" label="Class applying for" :options="$classes" placeholder="Choose…" required />
                </div>
                <x-field name="previous_school" label="Present or last school" />
                <x-field name="medical_notes" label="Allergies or medical needs we should know about" type="textarea" />
            </fieldset>
            <fieldset class="space-y-3">
                <legend class="font-medium text-gray-900">Parent or guardian</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-field name="parent_name" label="Full name" required />
                    <x-select name="relationship" label="Relationship to the child" :options="['mother' => 'Mother', 'father' => 'Father', 'guardian' => 'Guardian', 'other' => 'Other']" required />
                    <x-field name="parent_phone" label="Phone (WhatsApp if possible)" type="tel" inputmode="tel" required help="We send updates about the application to this number." />
                    <x-field name="parent_email" label="Email (optional)" type="email" />
                </div>
                <x-field name="address" label="Home address" />
            </fieldset>
            <fieldset class="space-y-3">
                <legend class="font-medium text-gray-900">Documents (optional)</legend>
                <p class="text-sm text-gray-600">Birth certificate, last report card or a passport photo. Up to 3 files: PDF, JPG or PNG, 5 MB each.</p>
                <input type="file" name="documents[]" multiple accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm">
                <x-input-error :messages="$errors->get('documents.*')" />
                <x-field name="applicant_notes" label="Anything else you would like the school to know" type="textarea" />
            </fieldset>
            <div class="rounded-md bg-gray-50 p-3 text-xs text-gray-600">
                <p class="font-medium text-gray-800">Privacy notice</p>
                <p class="mt-1">{{ $currentSchool->name }} uses these details only to consider this application and, if the child is admitted, to keep their school record. They are stored securely by FigureEdu on the school's behalf, are not shared with anyone else, and are deleted on request if the child is not admitted. You can ask the school to see or correct them at any time (Nigeria Data Protection Act 2023).</p>
                <label class="mt-2 flex items-start gap-2 text-sm text-gray-800"><input type="checkbox" name="consent" value="1" class="mt-0.5 rounded border-gray-300" @checked(old('consent'))> I am the child's parent or guardian and I agree to the school using these details as described.</label>
                <x-input-error :messages="$errors->get('consent')" />
            </div>
            <x-primary-button class="w-full justify-center">Submit application</x-primary-button>
        </form>
    @endif
</x-guest-layout>
