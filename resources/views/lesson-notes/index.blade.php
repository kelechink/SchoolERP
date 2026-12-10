<x-page title="Weekly lesson notes" width="max-w-5xl">
    @include('lesson-notes._tabs')
    @if ($pairs->isNotEmpty())
        <x-card title="Submit a lesson note" subtitle="The topic and objectives come from your approved scheme of work for that week; change them if the class is ahead or behind.">
            <form method="POST" action="{{ route('lesson-notes.store') }}" class="space-y-3"
                x-data="noteForm(@js($plan), @js($termStart), @js(old('pair', $pairs->keys()->first())), @js(old('week_starting', now()->startOfWeek()->toDateString())), @js(old('topic', '')), @js(old('objectives', '')))" x-init="fill()">
                @csrf
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-select name="pair" label="Class and subject" :options="$pairs->all()" x-model="pair" x-on:change="fill()" />
                    <x-field name="week_starting" label="Week starting" type="date" :value="now()->startOfWeek()->toDateString()" x-model="week" x-on:change="fill()" required />
                </div>
                <p class="text-sm" :class="planned ? 'text-green-700' : 'text-gray-500'" x-text="planned ? 'Week ' + weekNo + ' of your scheme: ' + planned.topic : (weekNo ? 'Week ' + weekNo + ': no approved scheme of work for this class yet.' : '')"></p>
                <x-field name="topic" label="Topic" x-model="topic" required />
                <x-field name="objectives" label="Objectives" type="textarea" x-model="objectives" />
                <x-field name="content" label="Lesson plan" type="textarea" rows="14" required />
                <div class="flex flex-wrap items-center gap-3">
                    <x-primary-button>Submit</x-primary-button>
                    @if ($canDraft)
                        <x-secondary-button type="submit" formaction="{{ route('lesson-notes.draft') }}" formnovalidate>Draft with AI</x-secondary-button>
                        <span class="text-xs text-gray-500">Writes a first draft for the topic above on the NERDC curriculum. It replaces what is in the lesson plan box.</span>
                    @endif
                </div>
            </form>
        </x-card>
    @endif
    @push('scripts')
    <script nonce="{{ Vite::cspNonce() }}">
        function noteForm(plan, termStart, pair, week, topic, objectives) {
            return {
                plan, pair, week, topic, objectives, planned: null, weekNo: null,
                fill() {
                    this.weekNo = termStart && this.week ? Math.floor((new Date(this.week) - new Date(termStart)) / 6048e5) + 1 : null;
                    const p = (this.plan[this.pair] || {})[this.weekNo] || null;
                    if (p && (!this.topic || this.planned)) { this.topic = p.topic; this.objectives = p.objectives || ''; }
                    this.planned = p;
                },
            };
        }
    </script>
    @endpush
    @if ($reviewer)
        <form method="GET" class="flex gap-2"><x-select name="status" :options="['submitted' => 'Waiting for review', 'approved' => 'Approved', 'returned' => 'Returned']" placeholder="All" :value="request('status')" data-autosubmit /></form>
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
