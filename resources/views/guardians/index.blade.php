<x-page title="Parents and guardians">
    <form method="GET"><x-text-input name="q" :value="request('q')" placeholder="Name, phone or email" class="w-full sm:w-80" /></form>
    <x-table :headers="['Name', 'Phone', 'Email', 'Children']">
        @forelse ($guardians as $g)
            <tr>
                <td class="p-3"><a href="{{ route('guardians.show', $g) }}" class="font-medium hover:underline">{{ $g->name }}</a></td>
                <td class="p-3 whitespace-nowrap">{{ \App\Support\Phone::local($g->phone) }}</td>
                <td class="p-3">{{ $g->email ?? '—' }}</td>
                <td class="p-3">{{ $g->students_count }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="p-3 text-gray-500">No parents found.</td></tr>
        @endforelse
    </x-table>
    {{ $guardians->links() }}
</x-page>
