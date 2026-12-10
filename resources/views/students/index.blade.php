<x-page title="Students">
    <x-slot name="actions">
        @can('imports.run')<x-button-link variant="secondary" :href="route('imports.create', 'students')">Import</x-button-link>@endcan
        @can('students.manage')<x-button-link variant="secondary" :href="route('students.photos')">Photos</x-button-link>@endcan
        @can('students.manage')<x-button-link :href="route('students.create')">Admit student</x-button-link>@endcan
    </x-slot>

    <form method="GET" class="flex flex-wrap gap-2">
        <x-text-input name="q" :value="request('q')" placeholder="Name or admission no." class="w-full sm:w-64" />
        <select name="arm" class="border-gray-300 rounded-md text-sm" aria-label="Class">
            <option value="">All classes</option>
            @foreach ($arms as $id => $label)<option value="{{ $id }}" @selected(request('arm') == $id)>{{ $label }}</option>@endforeach
        </select>
        <select name="status" class="border-gray-300 rounded-md text-sm" aria-label="Status">
            @foreach (['active' => 'Active', 'withdrawn' => 'Withdrawn', 'transferred' => 'Transferred', 'graduated' => 'Graduated', 'all' => 'All'] as $k => $v)
                <option value="{{ $k }}" @selected((request('status') ?: 'active') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <x-secondary-button type="submit">Filter</x-secondary-button>
    </form>
    <p class="text-sm text-gray-600">{{ number_format($total) }} active students</p>

    <x-table :headers="['Name', 'Admission no.', 'Class', 'Gender']">
        @forelse ($students as $student)
            <tr>
                <td class="p-3"><a href="{{ route('students.show', $student) }}" class="font-medium text-gray-900 hover:underline">{{ $student->fullName() }}</a></td>
                <td class="p-3 whitespace-nowrap">{{ $student->admission_no }}</td>
                <td class="p-3 whitespace-nowrap">{{ $student->currentEnrollment?->classArm->label() ?? '—' }}</td>
                <td class="p-3">{{ ucfirst($student->gender) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="p-3 text-gray-500">No students found.</td></tr>
        @endforelse
    </x-table>
    {{ $students->links() }}
</x-page>
