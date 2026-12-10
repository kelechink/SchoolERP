@php($tz = config('figureedu.timezone'))
@php($label = ['not_started' => 'Not started', 'in_progress' => 'Writing', 'submitted' => 'Submitted'])
<x-page :title="$test->title" width="max-w-6xl">
    <x-slot name="actions"><x-button-link :href="route('cbt.index')">All tests</x-button-link></x-slot>
    <x-input-error :messages="$errors->get('send')" />
    <p class="text-sm text-gray-600">{{ $test->schoolClass->name }} ({{ $arms->map->label()->join(', ') }}) · {{ $test->subject->name }} ·
        {{ $test->question_count }} questions in {{ $test->duration_minutes }} minutes · open {{ $test->opens_at->timezone($tz)->format('D j M g:ia') }} to {{ $test->closes_at->timezone($tz)->format('D j M g:ia') }}
        @if ($test->component) · fills {{ $test->component->name }} (out of {{ $test->component->max_score }})@endif</p>

    @if (session('error'))<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>@endif
    @if ($test->isPractice())
        <x-card>
            <div class="flex flex-wrap items-center gap-3">
                @if ($test->status === 'draft')
                    <p class="grow text-sm text-amber-800">Drafted by the AI from {{ $test->lessonNote ? 'the lesson note "'.$test->lessonNote->topic.'"' : 'a lesson note' }}. Check each question, remove any you don't want, then publish. Students see it straight away.</p>
                    @if ($test->lessonNote)
                        <form method="POST" action="{{ route('cbt.practice.act', $test) }}" onsubmit="return confirm('Throw these questions away and draft a new set?')" x-data="{ busy: false }" @submit="busy = true">@csrf<input type="hidden" name="action" value="redraft"><x-secondary-button type="submit" x-bind:disabled="busy"><span x-text="busy ? 'Drafting…' : 'Draft again'">Draft again</span></x-secondary-button></form>
                    @endif
                    <form method="POST" action="{{ route('cbt.practice.act', $test) }}">@csrf<input type="hidden" name="action" value="publish"><x-primary-button>Publish to students</x-primary-button></form>
                @else
                    <p class="grow text-sm">Students go to <strong>{{ route('cbt.sit.login') }}</strong> and sign in with their admission number and <strong>practice PIN</strong>. Practice does not count towards results.</p>
                    @if ($test->status === 'published')
                        <form method="POST" action="{{ route('cbt.act', $test) }}" onsubmit="return confirm('Close this practice quiz now?')">@csrf<input type="hidden" name="action" value="close"><x-danger-button>Close now</x-danger-button></form>
                    @endif
                @endif
            </div>
            @if ($test->sources)
                <details class="mt-3 text-sm"><summary class="cursor-pointer text-gray-600">Sources the AI checked</summary>
                    <ul class="mt-1 list-disc pl-5 text-xs text-gray-600">@foreach (explode("\n", $test->sources) as $src)<li class="break-all">{{ $src }}</li>@endforeach</ul></details>
            @endif
        </x-card>
        @if ($questions->isNotEmpty())
            <x-card title="Questions ({{ $questions->count() }})" subtitle="Each student gets all of them in a shuffled order, then sees the right answers and explanations.">
                <ol class="divide-y divide-gray-100">
                    @foreach ($questions as $q)
                        <li class="py-3">
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-sm font-medium">{{ $loop->iteration }}. {{ $q->body }}</p>
                                <span class="flex shrink-0 items-center gap-2 text-xs">
                                    @if ($q->lesson_note_id !== $test->lesson_note_id)<span class="rounded-full bg-purple-100 px-2 py-0.5 text-purple-800">Revision</span>@endif
                                    @if ($q->difficulty)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ ucfirst($q->difficulty) }}</span>@endif
                                    <form method="POST" action="{{ route('cbt.practice.act', $test) }}">@csrf<input type="hidden" name="action" value="remove"><input type="hidden" name="question" value="{{ $q->id }}"><button class="text-red-600 hover:underline">Remove</button></form>
                                </span>
                            </div>
                            <ul class="mt-1 grid gap-x-6 text-sm sm:grid-cols-2">
                                @foreach ($q->options as $j => $opt)<li @class(['font-semibold text-emerald-700' => $j === $q->answer])>{{ chr(65 + $j) }}. {{ $opt }} @if ($j === $q->answer)✓@endif</li>@endforeach
                            </ul>
                            @if ($q->explanation)<p class="mt-1 text-xs text-gray-600">Why: {{ $q->explanation }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </x-card>
        @endif
    @else
    <x-card>
        <div class="flex flex-wrap items-center gap-3">
            @if ($test->status === 'draft')
                <p class="grow text-sm text-amber-800">Draft. Publishing creates a PIN for each student in the chosen arms.</p>
                <form method="POST" action="{{ route('cbt.act', $test) }}">@csrf<input type="hidden" name="action" value="publish"><x-primary-button>Publish</x-primary-button></form>
            @else
                <p class="grow text-sm">Students go to <strong>{{ route('cbt.sit.login') }}</strong> and sign in with their admission number and PIN.</p>
                <x-button-link :href="route('cbt.slips', $test)" target="_blank">Print PIN slips</x-button-link>
                @if ($test->status === 'published')
                    <form method="POST" action="{{ route('cbt.act', $test) }}">@csrf<input type="hidden" name="action" value="publish"><x-secondary-button type="submit">Add PINs for new students</x-secondary-button></form>
                    <form method="POST" action="{{ route('cbt.act', $test) }}" onsubmit="return confirm('Close the test now? Anyone still writing is submitted.')">@csrf<input type="hidden" name="action" value="close"><x-danger-button>Close now</x-danger-button></form>
                @else
                    <form method="POST" action="{{ route('cbt.act', $test) }}" class="flex items-end gap-2">@csrf<input type="hidden" name="action" value="reopen">
                        <x-field name="closes_at" label="Reopen until" type="datetime-local" :value="now($tz)->addHour()->format('Y-m-d\TH:i')" /><x-secondary-button type="submit">Reopen</x-secondary-button></form>
                @endif
                @if ($test->component && $stats['done'])
                    <form method="POST" action="{{ route('cbt.act', $test) }}">@csrf<input type="hidden" name="action" value="send"><x-primary-button>{{ $test->scores_sent_at ? 'Send scores again' : 'Send scores to '.$test->component->name }}</x-primary-button></form>
                @endif
            @endif
        </div>
        @if ($test->scores_sent_at)<p class="mt-2 text-xs text-gray-500">Scores last sent {{ $test->scores_sent_at->timezone($tz)->format('j M, g:ia') }}.</p>@endif
    </x-card>
    @endif

    @if ($attempts->isNotEmpty())
        <div class="grid gap-4 sm:grid-cols-5">
            <x-card><p class="text-sm text-gray-500">Submitted</p><p class="text-2xl font-semibold">{{ $stats['done'] }} / {{ $attempts->count() }}</p></x-card>
            <x-card><p class="text-sm text-gray-500">Writing now</p><p class="text-2xl font-semibold">{{ $stats['in_progress'] }}</p></x-card>
            <x-card><p class="text-sm text-gray-500">Average</p><p class="text-2xl font-semibold">{{ $stats['average'] !== null ? round($stats['average']).'%' : '—' }}</p></x-card>
            <x-card><p class="text-sm text-gray-500">Highest</p><p class="text-2xl font-semibold">{{ $stats['highest'] !== null ? round($stats['highest']).'%' : '—' }}</p></x-card>
            <x-card><p class="text-sm text-gray-500">Lowest</p><p class="text-2xl font-semibold">{{ $stats['lowest'] !== null ? round($stats['lowest']).'%' : '—' }}</p></x-card>
        </div>
        <x-table :headers="['Student', 'Admission no.', 'Status', 'Score', '']">
            @foreach ($attempts as $a)
                <tr>
                    <td class="p-3 font-medium">{{ $a->student->fullName() }}</td>
                    <td class="p-3">{{ $a->student->admission_no }}</td>
                    <td class="p-3">{{ $label[$a->state()] }}@if ($a->state() === 'in_progress')<span class="text-xs text-gray-500"> · until {{ $a->ends_at->timezone($tz)->format('g:ia') }}</span>@endif</td>
                    <td class="p-3">{{ $a->submitted_at ? $a->correct.'/'.$a->total.' ('.rtrim(rtrim(number_format($a->percent, 1), '0'), '.').'%)' : '—' }}</td>
                    <td class="p-3 text-right">
                        @if ($a->state() === 'in_progress')
                            <form method="POST" action="{{ route('cbt.act', $test) }}" class="inline">@csrf<input type="hidden" name="action" value="extra"><input type="hidden" name="attempt" value="{{ $a->ulid }}"><input type="hidden" name="minutes" value="10"><button class="text-xs text-indigo-700 underline">+10 min</button></form>
                        @endif
                        @if ($a->state() !== 'not_started')
                            <form method="POST" action="{{ route('cbt.act', $test) }}" class="inline" onsubmit="return confirm('Wipe this attempt so the student can start again?')">@csrf<input type="hidden" name="action" value="reset"><input type="hidden" name="attempt" value="{{ $a->ulid }}"><button class="ms-2 text-xs text-red-700 underline">Reset</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif

    @if ($analysis->isNotEmpty())
        <x-card title="Question by question" subtitle="Hardest first. A question most students got wrong may need reteaching, or may have the wrong answer marked.">
            <ol class="divide-y text-sm">
                @foreach ($analysis as $row)
                    <li class="py-2">
                        <div class="flex justify-between gap-3"><span>{{ $row['question']->body }}</span>
                            <span class="shrink-0 font-semibold {{ ($row['percent'] ?? 100) < 40 ? 'text-red-700' : (($row['percent'] ?? 0) >= 70 ? 'text-green-700' : 'text-amber-700') }}">{{ $row['percent'] === null ? 'not seen' : $row['percent'].'% right' }}</span></div>
                        <p class="text-xs text-gray-500">@foreach ($row['question']->options as $i => $o){{ chr(65 + $i) }}. {{ $o }}{{ $i === $row['question']->answer ? ' ✓' : '' }} ({{ $row['picks'][$i] }})@if (! $loop->last) · @endif @endforeach</p>
                    </li>
                @endforeach
            </ol>
        </x-card>
    @endif
</x-page>
