<x-page title="Support tickets">
    <x-slot name="actions"><x-button-link variant="secondary" :href="route('admin.visits.index')">Visit log</x-button-link></x-slot>
    <div class="flex flex-wrap items-center gap-4 text-sm">
        @foreach (['active' => 'Open and waiting', 'open' => 'Waiting for us', 'waiting' => 'Waiting for school', 'resolved' => 'Solved', 'all' => 'All'] as $k => $label)
            <a href="{{ route('admin.support.index', ['status' => $k]) }}" @class(['underline' => (request('status') ?: 'active') === $k, 'text-indigo-700'])>{{ $label }}</a>
        @endforeach
        <span class="ml-auto text-gray-600">Last 30 days: first reply {{ $avgResponse !== null ? $avgResponse.' min' : '—' }} on average, solved in {{ $avgResolve !== null ? $avgResolve.' h' : '—' }}</span>
    </div>
    <x-table :headers="['School', 'Request', 'Category', 'Priority', 'Status', 'First reply', 'Solved']">
        @forelse ($tickets as $t)
            <tr @class(['bg-red-50' => $t->isOverdue()])>
                <td class="p-3">{{ $t->school->name }}</td>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('admin.support.show', $t->ulid) }}">{{ $t->subject }}</a>
                    <span class="block text-xs text-gray-500">{{ $t->raiser?->name }} · {{ $t->created_at->diffForHumans() }}</span></td>
                <td class="p-3">{{ \App\Models\SupportTicket::CATEGORIES[$t->category] ?? $t->category }}</td>
                <td class="p-3 {{ $t->priority === 'urgent' ? 'font-semibold text-red-700' : '' }}">{{ ucfirst($t->priority) }}</td>
                <td class="p-3">{{ ucfirst($t->status) }}</td>
                <td class="p-3">{{ $t->first_response_at ? $t->responseMinutes().' min' : ($t->isOverdue() ? 'Overdue' : 'Not yet') }}</td>
                <td class="p-3">{{ $t->resolved_at ? round($t->created_at->diffInMinutes($t->resolved_at) / 60, 1).' h' : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">Nothing here.</td></tr>
        @endforelse
    </x-table>
    {{ $tickets->links() }}
</x-page>
