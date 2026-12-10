<x-page title="Attendance" width="max-w-4xl">
    <p class="text-sm text-gray-600">{{ now(config('figureedu.timezone'))->format('l j F Y') }}. Take each register once a day; it works without internet and sends when you reconnect.</p>
    <x-table :headers="['Class', 'Today', '']">
        @forelse ($arms as $arm)
            @php($m = $marked[$arm->id] ?? null)
            <tr>
                <td class="p-3">{{ $arm->label() }}</td>
                <td class="p-3">{{ $m ? $m->n.' marked, '.$m->absent.' absent' : 'Not taken' }}</td>
                <td class="p-3 text-right"><a class="text-indigo-700 hover:underline" href="{{ route('attendance.show', $arm) }}">{{ $m ? 'Open' : 'Take register' }}</a></td>
            </tr>
        @empty
            <tr><td colspan="3" class="p-3 text-gray-500">You are not the class teacher of any class.</td></tr>
        @endforelse
    </x-table>
</x-page>
