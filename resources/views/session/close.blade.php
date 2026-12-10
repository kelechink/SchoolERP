<x-page title="Close the term" width="max-w-5xl">
    <x-card :title="$term->label()" :subtitle="$term->isClosed() ? 'Closed '.$term->closed_at->timezone(config('figureedu.timezone'))->format('j M Y, H:i') : 'Ends '.$term->ends_on->format('j M Y')">
        @if ($check)
            <dl class="grid gap-4 sm:grid-cols-3 text-sm">
                <div class="rounded-md p-3 {{ $check['unpublished'] ? 'bg-amber-50' : 'bg-green-50' }}">
                    <dt class="text-gray-600">Classes with unpublished results</dt>
                    <dd class="text-2xl font-semibold">{{ $check['unpublished'] }}</dd>
                </div>
                <div class="rounded-md p-3 {{ $check['missing'] ? 'bg-amber-50' : 'bg-green-50' }}">
                    <dt class="text-gray-600">Missing scores</dt>
                    <dd class="text-2xl font-semibold">{{ number_format($check['missing']) }}</dd>
                </div>
                <div class="rounded-md p-3 bg-gray-50">
                    <dt class="text-gray-600">Owed by {{ $check['owing_students'] }} students</dt>
                    <dd class="text-2xl font-semibold">{{ \App\Support\Money::format($check['owing_kobo']) }}</dd>
                    <dd class="text-xs text-gray-500">Carried forward onto next term's invoices.
                        @can('fees.view')<a class="text-indigo-700 underline" href="{{ route('fees.debtors') }}">Debtors list</a>@endcan
                    </dd>
                </div>
            </dl>
        @else
            <p class="text-sm text-gray-700">
                @if ($isLastTerm)
                    This was the last term of {{ $term->academicSession->name }}. Promote students, then start the next session.
                @else
                    Closed. {{ $following ? 'Make '.$following->label().' current from Setup if it is not already.' : '' }}
                @endif
            </p>
        @endif
    </x-card>

    @if ($check)
        <x-table :headers="['Class', 'Students', 'Results', 'Missing scores', '']">
            @foreach ($check['arms'] as $row)
                <tr>
                    <td class="p-3 font-medium">{{ $row['arm']->label() }}</td>
                    <td class="p-3">{{ $row['students'] }}</td>
                    <td class="p-3">
                        <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $row['status'] === 'published', 'bg-amber-100 text-amber-800' => $row['status'] !== 'published'])>{{ ucfirst($row['status']) }}</span>
                    </td>
                    <td class="p-3 {{ $row['missing'] ? 'text-amber-700' : 'text-gray-500' }}">{{ $row['missing'] ?: 'None' }}</td>
                    <td class="p-3 text-right">
                        @can('results.review')<a class="text-indigo-700 hover:underline" href="{{ route('results.broadsheet', $row['arm']) }}">Broadsheet</a>@endcan
                    </td>
                </tr>
            @endforeach
        </x-table>

        <x-card title="Close {{ $term->name }}">
            <form method="POST" action="{{ route('session.close') }}" class="space-y-3" x-data="{ force: false }">
                @csrf
                <p class="text-sm text-gray-600">Closing records the checklist above in the audit log
                    @if (! $isLastTerm && $following) and makes {{ $following->label() }} the current term @endif.
                </p>
                @if ($check['unpublished'])
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="force" value="1" x-model="force" class="rounded border-gray-300"> Close anyway with unpublished results</label>
                    <div x-show="force"><x-field name="reason" label="Reason" /></div>
                @endif
                <x-primary-button onclick="return confirm('Close {{ $term->name }}?')">Close term</x-primary-button>
            </form>
        </x-card>
    @endif

    @if ($isLastTerm)
        <x-card title="Promotion to {{ $nextSession?->name ?? 'the next session' }}">
            @if (! $nextSession)
                <p class="text-sm text-gray-700">Add the next session first in <a class="text-indigo-700 underline" href="{{ route('setup.sessions') }}">Sessions and terms</a>.</p>
            @elseif (! $promotionReady)
                <p class="text-sm text-gray-700">Close this term first.</p>
            @else
                <p class="text-sm text-gray-700">{{ $promoted }} moved, {{ $toPromote }} still to decide.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-button-link :href="route('session.promotion')">Promote students</x-button-link>
                    @if ($toPromote === 0)
                        <form method="POST" action="{{ route('session.start') }}">@csrf<x-primary-button>Start {{ $nextSession->name }}</x-primary-button></form>
                    @endif
                </div>
            @endif
        </x-card>
    @endif
</x-page>
