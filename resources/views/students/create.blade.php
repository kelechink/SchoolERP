<x-page title="Admit a student" width="max-w-4xl">
    <form method="POST" action="{{ route('students.store') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        <x-card title="Student">@include('students._form')</x-card>
        <x-card title="Parent or guardian" subtitle="If the phone number is already on file, the student is linked to that parent (siblings share one parent account).">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="guardian_name" label="Full name" required />
                <x-select name="guardian_relationship" label="Relationship" :options="['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian', 'sponsor' => 'Sponsor']" />
                <x-field name="guardian_phone" label="Phone (WhatsApp)" type="tel" required />
                <x-field name="guardian_email" label="Email" type="email" />
            </div>
        </x-card>
        <x-primary-button>Admit</x-primary-button>
    </form>
</x-page>
