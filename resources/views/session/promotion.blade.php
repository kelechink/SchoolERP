<x-page :title="'Promotion: '.$session->name.' to '.$next->name" width="max-w-5xl">
    <x-slot name="actions"><x-button-link variant="secondary" :href="route('session.index')">Back to term close</x-button-link></x-slot>

    <x-card>
        <p class="text-sm text-gray-700">
            Proposals use each student's average over the session's terms: at or above {{ rtrim(rtrim(number_format($passMark, 2), '0'), '.') }}
            they move up a class, below it they repeat. The final class graduates. Change any row before applying;
            students already moved are not touched again.
        </p>
        <ul class="mt-3 flex flex-wrap gap-2 text-xs">
            @foreach (['promote' => 'To promote', 'repeat' => 'To repeat', 'graduate' => 'To graduate', 'done' => 'Already moved'] as $k => $label)
                <li class="rounded-full bg-gray-100 px-3 py-1">{{ $label }}: {{ $summary[$k] ?? 0 }}</li>
            @endforeach
        </ul>
        @unless ($ready)
            <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-800">Close the last term of {{ $session->name }} before applying.</p>
        @endunless
    </x-card>

    <form method="GET" class="flex items-end gap-3">
        <x-select name="arm" label="Class" :options="$arms->mapWithKeys(fn ($a) => [$a->ulid => $a->label()])" :value="$arm?->ulid" placeholder="Choose a class" />
        <x-secondary-button type="submit">Show</x-secondary-button>
    </form>

    @if ($arm)
        <form method="POST" action="{{ route('session.promote') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="arm" value="{{ $arm->ulid }}">
            <x-table :headers="['Student', 'Average', 'Decision', 'Next class']">
                @forelse ($rows as $row)
                    <tr>
                        <td class="p-3">{{ $row['student']->fullName() }}</td>
                        <td class="p-3">{{ $row['average'] ?? 'No results' }}</td>
                        <td class="p-3">
                            @if ($row['done'])
                                {{ \App\Models\Promotion::DECISIONS[$row['done']->decision] }}
                            @else
                                <select name="decisions[{{ $row['student']->ulid }}]" class="border-gray-300 rounded-md text-sm" @disabled(! $ready)>
                                    @foreach (\App\Models\Promotion::DECISIONS as $k => $label)
                                        <option value="{{ $k }}" @selected($row['decision'] === $k)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </td>
                        <td class="p-3 text-gray-600">{{ $row['done'] ? ($row['done']->toArm?->label() ?? '—') : ($row['to']?->label() ?? '—') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-3 text-gray-500">No students in this class.</td></tr>
                @endforelse
            </x-table>
            @if ($ready && $rows->whereNull('done')->isNotEmpty())
                <x-primary-button>Apply for {{ $arm->label() }}</x-primary-button>
            @endif
        </form>
    @endif
</x-page>
