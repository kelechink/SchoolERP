<x-page :title="$guardian->name" width="max-w-3xl">
    <x-slot name="actions">@if ($currentSchool->hasModule('communication') && auth()->user()->canAny(['chat.manage', 'messages.send']))<form method="POST" action="{{ route('chat.start') }}">@csrf<input type="hidden" name="guardian" value="{{ $guardian->ulid }}"><x-primary-button>Message in app</x-primary-button></form>@endif @can('guardians.manage')<x-button-link :href="route('guardians.edit', $guardian)">Edit</x-button-link>@endcan</x-slot>
    <x-card>
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
            <div><dt class="text-gray-500">Phone</dt><dd>{{ \App\Support\Phone::local($guardian->phone) }}</dd></div>
            <div><dt class="text-gray-500">Other phone</dt><dd>{{ \App\Support\Phone::local($guardian->alt_phone) ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">Email</dt><dd>{{ $guardian->email ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">Occupation</dt><dd>{{ $guardian->occupation ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-gray-500">Address</dt><dd>{{ $guardian->address ?? '—' }}</dd></div>
        </dl>
    </x-card>
    <x-card title="Children">
        <ul class="text-sm space-y-1">
            @foreach ($guardian->students as $s)
                <li><a href="{{ route('students.show', $s) }}" class="hover:underline">{{ $s->fullName() }}</a>
                    <span class="text-gray-500">{{ $s->currentEnrollment?->classArm->label() }} · {{ $s->pivot->relationship }}</span></li>
            @endforeach
        </ul>
    </x-card>
</x-page>
