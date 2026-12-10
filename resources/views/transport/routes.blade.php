<x-page title="Routes and stops">
    @include('transport._nav')
    <x-table :headers="['Route', 'Stops', 'Children', 'Buses', 'Status']">
        @forelse ($routes as $r)
            <tr>
                <td class="p-3 font-medium"><a href="{{ route('transport.routes.show', $r) }}" class="text-indigo-700 underline">{{ $r->name }}</a></td>
                <td class="p-3">{{ $r->stops_count }}</td><td class="p-3">{{ $r->assignments_count }}</td><td class="p-3">{{ $r->buses_count }}</td>
                <td class="p-3">{{ $r->is_active ? 'In use' : 'Not in use' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No routes yet.</td></tr>
        @endforelse
    </x-table>
    <x-card title="Add a route">
        <form method="POST" action="{{ route('transport.routes.store') }}" class="grid gap-3 sm:grid-cols-3">@csrf
            <x-field name="name" label="Name" placeholder="e.g. Gwarinpa – Life Camp" required />
            <x-field name="notes" label="Notes" class="sm:col-span-2" />
            <div><x-primary-button>Add route</x-primary-button></div>
        </form>
    </x-card>
</x-page>
