<x-page title="Trip history">
    @include('transport._nav')
    <form method="GET" class="flex gap-2">
        <select name="bus" class="rounded-md border-gray-300 text-sm" aria-label="Bus" onchange="this.form.submit()">
            <option value="">All buses</option>
            @foreach ($buses as $u => $n)<option value="{{ $u }}" @selected(request('bus') === $u)>{{ $n }}</option>@endforeach
        </select>
    </form>
    <p class="text-sm text-gray-600">Trips are kept for 30 days.</p>
    <x-table :headers="['Date', 'Bus', 'Route', 'Trip', 'Started', 'Ended', 'Children', 'Started by']">
        @forelse ($trips as $t)
            @php($tz = config('figureedu.timezone'))
            <tr>
                <td class="p-3"><a href="{{ route('transport.trips.show', $t) }}" class="text-indigo-700 underline">{{ $t->started_at->setTimezone($tz)->format('D j M') }}</a></td>
                <td class="p-3">{{ $t->bus?->name }}</td><td class="p-3">{{ $t->route?->name }}</td><td class="p-3">{{ ucfirst($t->kind) }}</td>
                <td class="p-3">{{ $t->started_at->setTimezone($tz)->format('g:ia') }}</td>
                <td class="p-3">{{ $t->ended_at?->setTimezone($tz)->format('g:ia') ?? 'Running' }}</td>
                <td class="p-3">{{ $t->boarded_count }}</td><td class="p-3">{{ $t->starter?->name }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="p-3 text-gray-500">No trips yet.</td></tr>
        @endforelse
    </x-table>
    {{ $trips->links() }}
</x-page>
