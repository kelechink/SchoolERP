@php($badge = ['draft' => 'bg-amber-100 text-amber-800', 'shared' => 'bg-sky-100 text-sky-800', 'acknowledged' => 'bg-green-100 text-green-800'])
<x-page title="Appraisals">
    @if ($mine->isNotEmpty() || $myQueries->isNotEmpty())
        <x-card title="Yours">
            <ul class="text-sm space-y-2">
                @foreach ($mine as $a)
                    <li><a class="text-indigo-700 underline" href="{{ route('appraisals.show', $a) }}">{{ $a->term->name }} appraisal</a> · overall {{ $a->overall }} / 5 ·
                        <span class="rounded-full px-2 py-0.5 text-xs {{ $badge[$a->status] }}">{{ $a->status === 'shared' ? 'Please read and acknowledge' : 'Acknowledged' }}</span></li>
                @endforeach
                @foreach ($myQueries as $q)
                    <li><a class="text-indigo-700 underline" href="{{ route('queries.show', $q) }}">{{ \App\Models\StaffQuery::KINDS[$q->kind] }}: {{ $q->subject }}</a> · {{ $q->created_at->format('j M Y') }}
                        @if ($q->kind === 'query' && ! $q->responded_at)<span class="rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">Reply needed</span>@endif</li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @if ($team->isNotEmpty())
        <x-card :title="($term?->name ?? 'This term').': staff appraisals'" subtitle="Opening a form shows attendance, lesson notes, scores entered, assignments and class results for the term, worked out for you.">
            @if (! $term)<p class="text-sm text-amber-700">Set the current term first.</p>@endif
            <x-table :headers="['Staff', 'Department', 'Status', 'Overall', '']">
                @foreach ($team as $s)
                    @php($a = $appraisals[$s->id] ?? null)
                    <tr>
                        <td class="p-3 font-medium">{{ $s->fullName() }}</td>
                        <td class="p-3">{{ $s->department?->name ?? '—' }}</td>
                        <td class="p-3">@if ($a)<span class="rounded-full px-2 py-0.5 text-xs {{ $badge[$a->status] }}">{{ ucfirst($a->status) }}</span>@else <span class="text-gray-500">Not started</span>@endif</td>
                        <td class="p-3">{{ $a?->overall ? $a->overall.' / 5' : '—' }}</td>
                        <td class="p-3">@if ($term)<form method="POST" action="{{ route('appraisals.open', $s) }}">@csrf<button class="text-sm text-indigo-700 underline">{{ $a ? 'Open' : 'Start' }}</button></form>@endif</td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>

        <x-card title="Queries and commendations">
            <form method="POST" action="{{ route('queries.store') }}" class="grid gap-3 sm:grid-cols-4 items-end">@csrf
                <x-select name="staff_id" label="Staff" :options="$team->mapWithKeys(fn ($s) => [$s->id => $s->fullName()])" placeholder="Choose…" required />
                <x-select name="kind" label="Type" :options="\App\Models\StaffQuery::KINDS" />
                <x-field name="subject" label="Subject" required class="sm:col-span-2" />
                <x-field name="details" label="Details" type="textarea" required class="sm:col-span-3" />
                <div><x-primary-button>Issue</x-primary-button></div>
            </form>
            <ul class="mt-4 divide-y text-sm">
                @foreach ($queries as $q)
                    <li class="py-2"><a class="text-indigo-700 underline" href="{{ route('queries.show', $q) }}">{{ $q->staff->fullName() }}: {{ $q->subject }}</a>
                        <span class="text-gray-500">· {{ \App\Models\StaffQuery::KINDS[$q->kind] }} · {{ $q->created_at->format('j M Y') }}</span>
                        @if ($q->kind === 'query')<span class="text-xs {{ $q->responded_at ? 'text-green-700' : 'text-amber-700' }}">{{ $q->responded_at ? 'Answered' : 'Awaiting reply' }}</span>@endif</li>
                @endforeach
            </ul>
        </x-card>
    @elseif ($mine->isEmpty() && $myQueries->isEmpty())
        <x-card><p class="text-sm text-gray-500">Nothing here yet. Your appraisals will appear here once they are shared with you.</p></x-card>
    @endif
</x-page>
