@php($badge = ['draft' => 'bg-amber-100 text-amber-800', 'published' => 'bg-green-100 text-green-800', 'closed' => 'bg-gray-100 text-gray-700'])
<x-page title="Computer-based tests">
    <x-card title="Your classes and subjects" subtitle="Build a question bank, then set timed tests from it. Students sit them on a school computer or phone with their admission number and a PIN.">
        <x-table :headers="['Class and subject', 'Questions in bank', '']">
            @forelse ($pairs as $pair => $label)
                <tr>
                    <td class="p-3 font-medium">{{ $label }}</td>
                    <td class="p-3">{{ $bank[$pair] ?? 0 }}</td>
                    <td class="p-3 text-right space-x-3"><a class="text-indigo-700 underline" href="{{ route('cbt.questions', $pair) }}">Question bank</a>
                        @if (($bank[$pair] ?? 0) > 0)<a class="text-indigo-700 underline" href="{{ route('cbt.create', $pair) }}">New test</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="3" class="p-3 text-gray-500">You have no subjects assigned. Ask the admin to assign them in Setup → Classes.</td></tr>
            @endforelse
        </x-table>
    </x-card>
    <x-table :headers="['Test', 'Class', 'Opens', 'Sat', 'Status']">
        @forelse ($tests as $t)
            <tr>
                <td class="p-3"><a class="text-indigo-700 underline" href="{{ route('cbt.show', $t) }}">{{ $t->title }}</a><br><span class="text-xs text-gray-500">{{ $t->subject->name }}</span></td>
                <td class="p-3">{{ $t->schoolClass->name }}</td>
                <td class="p-3">{{ $t->opens_at->timezone(config('figureedu.timezone'))->format('D j M, g:ia') }}</td>
                <td class="p-3">{{ $t->submitted_count }} / {{ $t->attempts_count }}</td>
                <td class="p-3"><span class="rounded-full px-2 py-0.5 text-xs {{ $badge[$t->status] }}">{{ ucfirst($t->status) }}</span></td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No tests yet.</td></tr>
        @endforelse
    </x-table>
</x-page>
