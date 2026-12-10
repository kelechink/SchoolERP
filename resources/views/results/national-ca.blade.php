<x-page title="National CA export" width="max-w-4xl">
    <p class="text-sm text-gray-600">One row per student and subject, with CA, exam and total, for state and national returns. Classes are matched by their national code, so it works whatever your school calls its classes.</p>

    <x-card>
        <form method="GET" action="{{ route('results.national-ca.export') }}" class="flex flex-wrap items-end gap-3">
            <label class="text-sm">
                <span class="block text-xs font-medium text-gray-600">Term</span>
                <select name="term" class="input mt-1">
                    @foreach ($terms as $t)<option value="{{ $t->ulid }}" @selected($t->id === $term->id)>{{ $t->label() }}</option>@endforeach
                </select>
            </label>
            <label class="text-sm">
                <span class="block text-xs font-medium text-gray-600">Class</span>
                <select name="class" class="input mt-1">
                    <option value="">All mapped classes</option>
                    @foreach ($classes->filter(fn ($c) => $c->national_code) as $class)<option value="{{ $class->ulid }}">{{ $class->name }} → {{ $class->national_code }}</option>@endforeach
                </select>
            </label>
            <button class="btn btn-primary">Download CSV</button>
        </form>
        <p class="mt-3 text-xs text-gray-500">{{ $published }} {{ str('class')->plural($published) }} published for {{ $term->label() }}. Compute results first; the export reads the latest computed totals.</p>
    </x-card>

    <x-card title="Class mapping" subtitle="Set or change a class's national code in Setup → Classes.">
        <div class="surface overflow-hidden">
            <table class="data-table">
                <thead><tr><th>Your class</th><th>Section</th><th>National code</th></tr></thead>
                <tbody>
                    @foreach ($classes as $class)
                        <tr>
                            <td class="font-medium text-gray-900">{{ $class->name }}</td>
                            <td>{{ $class->section->name }}</td>
                            <td>@if ($class->national_code)<span class="font-mono text-xs">{{ $class->national_code }}</span>@else<span class="text-amber-700">Not mapped, so left out</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>
</x-page>
