<x-page :title="$arm->label().' · '.$subject->name" width="max-w-5xl">
    <p class="text-sm text-gray-600">{{ $term->label() }} · Choose a level for each child and add a short note on what you saw. These appear on the report card instead of scores.</p>

    @if ($locked)
        <div class="alert alert-warning" role="alert">These results are published, so observations can no longer change.</div>
    @endif

    <div class="flex flex-wrap gap-2 text-xs">
        @foreach ($levels as $level)
            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-700"><b>{{ $level->grade }}</b> · {{ $level->remark }}</span>
        @endforeach
    </div>

    <form method="POST" action="{{ route('results.observations.save', [$arm, $subject]) }}" class="space-y-4">
        @csrf
        <div class="surface overflow-hidden">
            <table class="data-table">
                <thead><tr><th>Child</th><th>Level</th><th class="w-1/2">Observation</th></tr></thead>
                <tbody>
                    @forelse ($students as $student)
                        @php($o = $observations->get($student->id))
                        <tr>
                            <td class="font-medium text-gray-900">{{ $student->fullName() }}</td>
                            <td>
                                <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="Level for {{ $student->fullName() }}">
                                    @foreach ($levels as $level)
                                        <label class="cursor-pointer">
                                            <input type="radio" class="peer sr-only" name="rows[{{ $student->ulid }}][descriptor]" value="{{ $level->grade }}" @checked($o?->descriptor === $level->grade) @disabled($locked)>
                                            <span class="inline-block rounded-md border border-gray-200 px-2 py-1 text-xs text-gray-700 peer-checked:border-indigo-600 peer-checked:bg-indigo-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500">{{ $level->grade }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </td>
                            <td><input type="text" name="rows[{{ $student->ulid }}][note]" value="{{ $o?->note }}" maxlength="500" class="input w-full" placeholder="e.g. Counts to 20 and recognises numerals" aria-label="Observation for {{ $student->fullName() }}" @disabled($locked)></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-gray-500">No children in this class yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @unless ($locked)<x-primary-button>Save observations</x-primary-button>@endunless
    </form>
</x-page>
