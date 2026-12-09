<x-page title="Departments" width="max-w-5xl">
    <x-slot name="actions">
        <x-button-link variant="secondary" :href="route('staff.index')">Staff</x-button-link>
        <x-button-link variant="secondary" :href="route('roles.index')">Roles</x-button-link>
    </x-slot>
    @if ($unassigned)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">{{ $unassigned }} active staff are not in any department yet. Open a department to move them in.</p>
    @endif

    @foreach (\App\Models\Department::KINDS as $kind => $label)
        @php($group = $departments->where('kind', $kind))
        @continue($group->isEmpty())
        <x-card :title="$label">
            <ul class="divide-y divide-gray-100">
                @foreach ($group as $d)
                    <li class="py-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <a class="font-medium text-indigo-700 hover:underline" href="{{ route('departments.show', $d) }}">{{ $d->name }}</a>
                            @if ($d->code)<span class="text-xs text-gray-500"> {{ $d->code }}</span>@endif
                            @if ($d->description)<p class="text-xs text-gray-500">{{ $d->description }}</p>@endif
                        </div>
                        <div class="text-sm text-gray-600">Head: {{ $d->head?->fullName() ?? 'not set' }} · {{ $d->staff_count }} staff</div>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endforeach

    @can('departments.manage')
        <x-card title="Add a department">
            <form method="POST" action="{{ route('departments.store') }}" class="grid sm:grid-cols-4 gap-3 items-end">
                @csrf
                <x-field name="name" label="Name" required />
                <x-field name="code" label="Short code" />
                <x-select name="kind" label="Type" :options="\App\Models\Department::KINDS" value="academic" />
                <x-primary-button>Add</x-primary-button>
                <x-field name="description" label="What it does" class="sm:col-span-4" />
            </form>
        </x-card>
    @endcan
</x-page>
