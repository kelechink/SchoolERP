<x-page title="Visit log" width="max-w-5xl">
    <x-card title="Record a visit">
        <form method="POST" action="{{ route('admin.visits.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <x-select name="school_id" label="School" :options="$schools" placeholder="Choose" />
            <x-field name="visited_on" label="Date" type="date" :value="today()->toDateString()" />
            <x-field name="visitor" label="Figuraid staff" />
            <div class="sm:col-span-3">
                <x-input-label for="work_done" value="What was done" />
                <textarea id="work_done" name="work_done" rows="3" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required></textarea>
            </div>
            <div class="sm:col-span-3"><x-field name="follow_ups" label="Follow-ups" /></div>
            <div><x-primary-button>Save visit</x-primary-button></div>
        </form>
    </x-card>
    <x-table :headers="['Date', 'School', 'Visitor', 'Work done', 'Signed off']">
        @forelse ($visits as $v)
            <tr>
                <td class="p-3 whitespace-nowrap">{{ $v->visited_on->format('j M Y') }}</td>
                <td class="p-3">{{ $v->school->name }}</td>
                <td class="p-3">{{ $v->visitor }}</td>
                <td class="p-3">{{ Str::limit($v->work_done, 120) }}</td>
                <td class="p-3">{{ $v->signed_off_at ? $v->signed_off_at->format('j M Y') : 'Not yet' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No visits recorded.</td></tr>
        @endforelse
    </x-table>
    {{ $visits->links() }}
</x-page>
