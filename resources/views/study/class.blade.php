<x-page title="Study helper: {{ $arm->label() }}">
    <x-slot name="actions">
        @if ($arms->count() > 1)
            <form method="GET" action="{{ route('study.class') }}">
                <select name="arm" class="input text-sm" data-autosubmit>@foreach ($arms as $a)<option value="{{ $a->ulid }}" @selected($a->is($arm))>{{ $a->label() }}</option>@endforeach</select>
            </form>
        @endif
    </x-slot>

    <p class="text-sm text-gray-600">What {{ $arm->label() }} asked the AI study helper in the last {{ $days }} days: {{ $total }} question{{ $total === 1 ? '' : 's' }}. Use it to see which topics need going over again in class and who may be struggling. Messages flagged for safety are not shown here; they go to the safeguarding staff.</p>

    <section class="surface mt-5 p-5">
        <h2 class="text-sm font-semibold text-gray-900">Topics several pupils asked about</h2>
        <ul class="mt-3 divide-y divide-gray-100 text-sm">
            @forelse ($topics as $topic)
                <li class="flex items-center justify-between gap-3 py-2"><span class="text-gray-900">{{ $topic['question'] }}</span><span class="shrink-0 text-xs text-gray-500">{{ $topic['pupils'] }} pupils · {{ $topic['times'] }} times</span></li>
            @empty
                <li class="py-2 text-gray-500">No topic asked by more than one pupil yet.</li>
            @endforelse
        </ul>
    </section>

    <section class="surface mt-5 overflow-x-auto p-5">
        <h2 class="text-sm font-semibold text-gray-900">Pupils</h2>
        <table class="mt-3 min-w-full text-sm">
            <thead><tr class="text-left text-xs uppercase tracking-wide text-gray-500"><th class="py-2 pe-4">Pupil</th><th class="py-2 pe-4">Questions</th><th class="py-2 pe-4">Days used</th><th class="py-2">Recent questions</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($rows as $row)
                    <tr class="align-top">
                        <td class="py-2 pe-4 whitespace-nowrap">{{ $row['student']->fullName() }}
                            @unless ($row['consent'])<div class="text-xs text-gray-400">No parent consent yet</div>@endunless
                            @if ($row['hitLimit'])<div class="text-xs text-amber-700">Reached the daily limit</div>@endif</td>
                        <td class="py-2 pe-4">{{ $row['count'] }}</td>
                        <td class="py-2 pe-4">{{ $row['days'] }}</td>
                        <td class="py-2 text-gray-600">{{ $row['recent']->map(fn ($q) => \Illuminate\Support\Str::limit($q, 70))->join(' · ') ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</x-page>
