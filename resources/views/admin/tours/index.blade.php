<x-page title="Guided tours" width="max-w-4xl">
    <x-table :headers="['Tour', 'Roles', 'Page', 'Version', 'Completed by', '']">
        @foreach ($tours as $t)
            <tr>
                <td class="p-3 font-medium">{{ $t->title }}<span class="block text-xs text-gray-500">{{ $t->key }} · {{ count($t->steps) }} steps</span></td>
                <td class="p-3">{{ implode(', ', $t->roles) }}</td>
                <td class="p-3">{{ $t->route }}</td>
                <td class="p-3">{{ $t->version }}</td>
                <td class="p-3">{{ $completed[$t->key] ?? 0 }} users</td>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('admin.tours.edit', $t) }}">Edit</a></td>
            </tr>
        @endforeach
    </x-table>
</x-page>
