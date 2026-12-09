<x-page :title="$department->name" width="max-w-5xl">
    <x-slot name="actions"><x-button-link variant="secondary" :href="route('departments.index')">All departments</x-button-link></x-slot>

    <x-card>
        <p class="text-sm text-gray-600">{{ \App\Models\Department::KINDS[$department->kind] ?? $department->kind }}@if ($department->code) · {{ $department->code }}@endif</p>
        @if ($department->description)<p class="mt-1">{{ $department->description }}</p>@endif
        <p class="mt-2 text-sm">Head of department: <strong>{{ $department->head?->fullName() ?? 'not set' }}</strong></p>
    </x-card>

    <x-table :headers="['Name', 'Job title', 'Roles', '']">
        @forelse ($members as $m)
            <tr>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('staff.show', $m) }}">{{ $m->fullName() }}</a></td>
                <td class="p-3">{{ $m->job_title ?? '—' }}</td>
                <td class="p-3 text-xs text-gray-600">{{ $m->user ? $m->user->roles->map(fn ($r) => config('figureedu.school_roles.'.$r->name))->join(', ') : 'No login' }}</td>
                <td class="p-3 text-xs">@if ($department->head_staff_id === $m->id)<span class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800">Head</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="4" class="p-3 text-gray-500">No staff in this department yet.</td></tr>
        @endforelse
    </x-table>

    @can('departments.manage')
        <div class="grid lg:grid-cols-2 gap-6">
            <x-card title="Edit department">
                <form method="POST" action="{{ route('departments.update', $department) }}" class="space-y-3">
                    @csrf @method('PUT')
                    <x-field name="name" label="Name" :value="$department->name" required />
                    <div class="grid grid-cols-2 gap-3">
                        <x-field name="code" label="Short code" :value="$department->code" />
                        <x-select name="kind" label="Type" :options="\App\Models\Department::KINDS" :value="$department->kind" />
                    </div>
                    <x-select name="head_staff_id" label="Head of department" :options="$members->concat($others)->mapWithKeys(fn ($s) => [$s->id => $s->fullName()])->all()" :value="$department->head_staff_id" placeholder="Not set" />
                    <x-field name="description" label="What it does" :value="$department->description" />
                    <x-primary-button>Save</x-primary-button>
                </form>
            </x-card>
            <x-card title="Move staff into this department">
                <form method="POST" action="{{ route('departments.members', $department) }}" class="space-y-3">
                    @csrf
                    <select name="staff[]" multiple size="10" aria-label="Staff to move" class="w-full border-gray-300 rounded-md text-sm">
                        @foreach ($others as $s)<option value="{{ $s->id }}">{{ $s->fullName() }}{{ $s->department_id ? '' : ' (no department)' }}</option>@endforeach
                    </select>
                    <p class="text-xs text-gray-500">Hold Ctrl (or Cmd) to pick several.</p>
                    <x-primary-button>Move in</x-primary-button>
                </form>
                @if ($members->isEmpty())
                    <form method="POST" action="{{ route('departments.destroy', $department) }}" class="mt-4" onsubmit="return confirm('Remove this department?')">@csrf @method('DELETE')<x-danger-button>Remove department</x-danger-button></form>
                @endif
            </x-card>
        </div>
    @endcan
</x-page>
