<x-page title="Lesson notes" width="max-w-5xl">
    @if ($pairs->isNotEmpty())
        <x-card title="Submit a lesson note">
            <form method="POST" action="{{ route('lesson-notes.store') }}" class="space-y-3">
                @csrf
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-select name="pair" label="Class and subject" :options="$pairs->all()" />
                    <x-field name="week_starting" label="Week starting" type="date" :value="now()->startOfWeek()->toDateString()" required />
                </div>
                <x-field name="topic" label="Topic" required />
                <x-field name="objectives" label="Objectives" type="textarea" />
                <x-field name="content" label="Lesson plan" type="textarea" required />
                <x-primary-button>Submit</x-primary-button>
            </form>
        </x-card>
    @endif
    @if ($reviewer)
        <form method="GET" class="flex gap-2"><x-select name="status" :options="['submitted' => 'Waiting for review', 'approved' => 'Approved', 'returned' => 'Returned']" placeholder="All" :value="request('status')" onchange="this.form.submit()" /></form>
    @endif
    <x-table :headers="['Week', 'Teacher', 'Class', 'Subject', 'Topic', 'Status']">
        @forelse ($notes as $n)
            <tr>
                <td class="p-3 whitespace-nowrap">{{ $n->week_starting->format('j M') }}</td>
                <td class="p-3">{{ $n->staff->fullName() }}</td>
                <td class="p-3">{{ $n->schoolClass->name }}</td>
                <td class="p-3">{{ $n->subject->name }}</td>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('lesson-notes.show', $n) }}">{{ $n->topic }}</a></td>
                <td class="p-3">{{ ['submitted' => 'Waiting for review', 'approved' => 'Approved', 'returned' => 'Returned'][$n->status] }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-3 text-gray-500">No lesson notes.</td></tr>
        @endforelse
    </x-table>
    {{ $notes->links() }}
</x-page>
