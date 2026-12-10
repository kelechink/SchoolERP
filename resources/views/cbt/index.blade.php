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
    <x-card title="Weekly practice" subtitle="Every Friday the AI turns each approved lesson note into a short practice quiz on what was taught that week, checks its facts, and adds revision questions the class got wrong before. You review and publish; marking is automatic and parents get the scores on Monday.">
        @if (session('error'))<p class="mb-3 rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>@endif
        @if ($notes->isNotEmpty())
            <p class="text-sm font-medium text-gray-700">Approved lesson notes without a practice quiz</p>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($notes as $note)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                        <span><span class="font-medium">{{ $note->schoolClass->name }} · {{ $note->subject->name }}</span>: {{ $note->topic }} <span class="text-gray-500">(week of {{ $note->week_starting->format('j M') }})</span></span>
                        <form method="POST" action="{{ route('cbt.practice.from-note', $note) }}" x-data="{ busy: false }" @submit="busy = true">@csrf
                            <x-secondary-button type="submit" x-bind:disabled="busy"><span x-text="busy ? 'Drafting… (up to a minute)' : 'Draft practice now'">Draft practice now</span></x-secondary-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-gray-500">Every recent approved lesson note has a practice quiz.</p>
        @endif

        @if ($arms->isNotEmpty())
            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-4 text-sm">
                <span class="text-gray-700">Practice PIN cards (each student keeps one PIN all session):</span>
                @foreach ($arms as $arm)
                    <a class="rounded-md border border-gray-200 px-2 py-1 text-indigo-700 hover:bg-indigo-50" href="{{ route('cbt.practice.cards', ['arm' => $arm->ulid]) }}">{{ $arm->label() }}</a>
                @endforeach
            </div>
        @endif

        @can('results.override')
            <details class="mt-4 border-t border-gray-100 pt-4">
                <summary class="cursor-pointer text-sm font-medium text-gray-700">Practice settings for the school</summary>
                <form method="POST" action="{{ route('cbt.practice.settings') }}" class="mt-3 grid gap-3 sm:grid-cols-2">@csrf @method('PUT')
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'] ?? true) class="rounded border-gray-300"> Draft practice every Friday</label>
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="research" value="1" @checked($settings['research'] ?? true) class="rounded border-gray-300"> Let the AI check facts on the web</label>
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="auto_publish" value="1" @checked($settings['auto_publish'] ?? false) class="rounded border-gray-300"> Publish without teacher review</label>
                    <span></span>
                    <x-field name="questions" label="New questions per quiz" type="number" min="3" max="20" :value="$settings['questions'] ?? 10" />
                    <x-field name="duration_minutes" label="Minutes allowed" type="number" min="5" max="90" :value="$settings['duration_minutes'] ?? 20" />
                    <div><x-primary-button>Save settings</x-primary-button></div>
                </form>
            </details>
        @endcan
    </x-card>

    @if ($practice->isNotEmpty())
        <x-table :headers="['Practice quiz', 'Class', 'Week', 'Done', 'Status']">
            @foreach ($practice as $t)
                <tr>
                    <td class="p-3"><a class="text-indigo-700 underline" href="{{ route('cbt.show', $t) }}">{{ $t->title }}</a><br><span class="text-xs text-gray-500">{{ $t->subject->name }}</span></td>
                    <td class="p-3">{{ $t->schoolClass->name }}</td>
                    <td class="p-3">{{ $t->week_starting?->format('j M') }}</td>
                    <td class="p-3">{{ $t->submitted_count }} / {{ $t->attempts_count }}</td>
                    <td class="p-3"><span class="rounded-full px-2 py-0.5 text-xs {{ $badge[$t->status] }}">{{ $t->status === 'draft' ? 'Needs review' : ucfirst($t->status) }}</span></td>
                </tr>
            @endforeach
        </x-table>
    @endif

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
