<x-page :title="$member->fullName()" width="max-w-4xl">
    <x-slot name="actions">@can('staff.manage')<x-button-link :href="route('staff.edit', $member)">Edit</x-button-link>@endcan</x-slot>
    @if ($member->status === 'exited')
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">Exited on {{ $member->exited_on?->format('j M Y') }}. Login disabled.</p>
    @endif
    <x-card>
        <dl class="grid gap-2 text-sm sm:grid-cols-3">
            <div><dt class="text-gray-500">Staff no.</dt><dd>{{ $member->staff_no }}</dd></div>
            <div><dt class="text-gray-500">Job</dt><dd>{{ $member->job_title ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">Department</dt><dd>@if ($member->department)<a class="text-indigo-700 hover:underline" href="{{ route('departments.show', $member->department) }}">{{ $member->department->name }}</a>@if ($member->department->head_staff_id === $member->id) (head)@endif @else — @endif</dd></div>
            <div><dt class="text-gray-500">Phone</dt><dd>{{ \App\Support\Phone::local($member->phone) ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">Email</dt><dd>{{ $member->email ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">Employment</dt><dd>{{ \App\Models\Staff::EMPLOYMENT_TYPES[$member->employment_type] ?? $member->employment_type }}</dd></div>
            <div><dt class="text-gray-500">Started</dt><dd>{{ $member->started_on?->format('j M Y') ?? '—' }}</dd></div>
            <div><dt class="text-gray-500">TRCN</dt><dd>{{ $member->trcn_number ?? '—' }}</dd></div>
            <div class="sm:col-span-3"><dt class="text-gray-500">Qualifications</dt><dd>{{ $member->qualifications ?? '—' }}</dd></div>
        </dl>
    </x-card>

    <x-card title="Teaching">
        <p class="text-sm"><span class="text-gray-500">Class teacher of:</span> {{ $member->classArms->map->label()->join(', ') ?: '—' }}</p>
        <ul class="mt-2 text-sm space-y-1">
            @forelse ($member->assignments as $a)
                <li>{{ $a->subject->name }} · {{ $a->classArm->label() }}</li>
            @empty
                <li class="text-gray-500">No subjects assigned. Assign them from Setup → Classes.</li>
            @endforelse
        </ul>
    </x-card>

    @can('users.manage')
        @if ($member->status === 'active')
            <x-card title="Login and roles" :subtitle="$member->user ? 'Signs in as '.$member->user->email : 'No login yet. Saving roles sends an invite to '.($member->email ?? 'their email (add one first)').'.'">
                <form method="POST" action="{{ route('staff.login', $member) }}">
                    @csrf @method('PUT')
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach ($roles as $key => $label)
                            @if ($key !== 'proprietor' || auth()->user()->hasRole('proprietor'))
                                <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="roles[]" value="{{ $key }}" class="rounded border-gray-300" @checked($member->user?->hasRole($key))> {{ $label }}</label>
                            @endif
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('roles')" class="mt-1" />
                    <div class="mt-3"><x-primary-button>Save roles</x-primary-button></div>
                </form>
            </x-card>
        @endif
    @endcan

    @can('staff.manage')
        @if ($member->status === 'active')
            <x-card title="Exit" subtitle="Resignation or termination. The login is disabled and signed out immediately.">
                <form method="POST" action="{{ route('staff.exit', $member) }}" class="grid gap-3 sm:grid-cols-3 items-end">
                    @csrf
                    <x-field name="exited_on" label="Exit date" type="date" :value="now()->toDateString()" />
                    <x-field name="reason" label="Reason" />
                    <x-danger-button>Record exit</x-danger-button>
                </form>
            </x-card>
        @endif
    @endcan
</x-page>
