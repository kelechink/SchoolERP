<x-page title="Report card printing">
    <x-table :headers="['Requested', 'Class', 'Term', 'Status', '']">
        @forelse ($batches as $b)
            <tr>
                <td class="p-3 whitespace-nowrap">{{ $b->created_at->diffForHumans() }}</td>
                <td class="p-3">{{ $b->classArm->label() }}</td>
                <td class="p-3">{{ $b->term->name }}</td>
                <td class="p-3">{{ ucfirst($b->status) }}@if ($b->status === 'done') ({{ $b->count }} cards)@endif @if ($b->status === 'failed')<span class="text-red-700">: {{ $b->error }}</span>@endif</td>
                <td class="p-3 text-right">@if ($b->status === 'done')<a class="text-indigo-700 hover:underline" href="{{ route('results.batches.download', $b) }}">Download PDF</a>@endif</td>
            </tr>
        @empty
            <tr><td class="p-3 text-gray-500" colspan="5">No report cards printed yet.</td></tr>
        @endforelse
    </x-table>
    <p class="text-sm text-gray-500">Large classes take a minute or two. Refresh this page to check.</p>
</x-page>
