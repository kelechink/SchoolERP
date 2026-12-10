<x-page title="Stocktakes">
    @include('inventory._nav')
    @can('inventory.manage')
        <x-card title="Start a stocktake" subtitle="Takes a snapshot of what the system expects on each shelf. Count, enter the numbers, then close it: each difference is recorded with your name.">
            <form method="POST" action="{{ route('inventory.counts.store') }}" class="flex flex-wrap items-end gap-3">@csrf
                <x-field name="notes" label="Notes (optional)" /><x-primary-button>Start</x-primary-button>
            </form>
        </x-card>
    @endcan
    <x-table :headers="['Started', 'Status', 'Lines', 'Started by', 'Closed']">
        @forelse ($counts as $c)
            <tr>
                <td class="p-3"><a href="{{ route('inventory.counts.show', $c) }}" class="text-indigo-700 underline">{{ $c->created_at->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}</a></td>
                <td class="p-3">{{ ucfirst($c->status) }}</td><td class="p-3">{{ $c->lines_count }}</td><td class="p-3">{{ $c->starter?->name }}</td>
                <td class="p-3">{{ $c->closed_at?->timezone(config('figureedu.timezone'))->format('j M Y') }} {{ $c->closer?->name }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No stocktakes yet.</td></tr>
        @endforelse
    </x-table>
    {{ $counts->links() }}
</x-page>
