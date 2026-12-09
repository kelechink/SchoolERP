<x-page title="Staff">
    <x-slot name="actions">
        @can('imports.run')<x-button-link variant="secondary" :href="route('imports.create', 'staff')">Import</x-button-link>@endcan
        <x-button-link variant="secondary" :href="route('departments.index')">Departments</x-button-link>
        <x-button-link variant="secondary" :href="route('roles.index')">Roles</x-button-link>
        @can('staff.manage')<x-button-link :href="route('staff.create')">Add staff</x-button-link>@endcan
    </x-slot>
    <form method="GET" class="flex gap-2">
        <x-text-input name="q" :value="request('q')" placeholder="Name or staff no." class="w-full sm:w-64" />
        <select name="department" class="border-gray-300 rounded-md text-sm" aria-label="Department">
            <option value="">All departments</option>
            @foreach ($departments as $d)<option value="{{ $d->ulid }}" @selected(request('department') === $d->ulid)>{{ $d->name }}</option>@endforeach
        </select>
        <select name="status" class="border-gray-300 rounded-md text-sm" aria-label="Status">
            <option value="active">Active</option>
            <option value="exited" @selected(request('status') === 'exited')>Exited</option>
        </select>
        <x-secondary-button type="submit">Filter</x-secondary-button>
    </form>
    <x-table :headers="['Name', 'Staff no.', 'Job', 'Department', 'Roles']">
        @forelse ($staff as $s)
            <tr>
                <td class="p-3"><a href="{{ route('staff.show', $s) }}" class="font-medium hover:underline">{{ $s->fullName() }}</a></td>
                <td class="p-3 whitespace-nowrap">{{ $s->staff_no }}</td>
                <td class="p-3">{{ $s->job_title ?? '—' }}</td>
                <td class="p-3">{{ $s->department?->name ?? '—' }}</td>
                <td class="p-3 text-xs text-gray-600">{{ $s->user ? $s->user->roles->map(fn ($r) => config('figureedu.school_roles.'.$r->name))->join(', ') : 'No login' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No staff found.</td></tr>
        @endforelse
    </x-table>
    {{ $staff->links() }}
</x-page>
