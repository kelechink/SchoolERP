<x-page title="Platform audit log" width="max-w-6xl">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Every change made from the back office: who, what, which school, when and from where. Entries cannot be edited or deleted.</p>
        <form method="GET"><input name="q" value="{{ request('q') }}" placeholder="Search actions" class="input w-64" aria-label="Search actions"></form>
    </div>
    <section class="surface overflow-x-auto">
        <table class="data-table w-full">
            <thead><tr><th>When</th><th>Who</th><th>Action</th><th>School</th><th>Details</th><th>IP</th></tr></thead>
            <tbody>
                @forelse ($entries as $e)
                    <tr>
                        <td class="whitespace-nowrap text-gray-600">{{ $e->created_at->format('j M Y, H:i') }}</td>
                        <td>{{ $e->causer?->name ?? '—' }}</td>
                        <td class="font-medium text-gray-900">{{ $e->description }}</td>
                        <td>{{ $schools[$e->school_id] ?? '—' }}</td>
                        <td class="text-xs text-gray-500">
                            @if ($e->event === 'admin')
                                {{ $e->properties['method'] ?? '' }} {{ collect($e->properties['parameters'] ?? [])->join(', ') }}@if (! empty($e->properties['fields'])) · fields: {{ implode(', ', array_slice($e->properties['fields'], 0, 8)) }}@endif
                            @else
                                {{ $e->event }}
                            @endif
                        </td>
                        <td class="text-xs text-gray-500">{{ $e->ip_address }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-gray-500">No back-office actions yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $entries->links() }}
</x-page>
