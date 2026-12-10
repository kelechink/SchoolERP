<x-page :title="'Import '.strtolower($importer->label())" width="max-w-4xl">
    <x-card title="1. Download the template" subtitle="Keep the column headings. One row per {{ ['staff' => 'staff member', 'students' => 'student', 'balances' => 'student who owes', 'results' => 'student, term and subject'][$type] }}.">
        <x-button-link variant="secondary" :href="route('imports.template', $type)">Download template</x-button-link>
        @if ($type === 'students')
            <p class="mt-3 text-sm text-gray-600">Class and arm must match Setup exactly (e.g. "JSS 1" and "A"). Parents are matched by phone number, so brothers and sisters share one parent account.</p>
        @elseif ($type === 'balances')
            <p class="mt-3 text-sm text-gray-600">Put what each student still owed in your old system, in naira. If the student already has an invoice this term it is added to it now; otherwise it goes on their next invoice as "Opening balance". Leave out students who owe nothing. Money paid in advance should be recorded as a payment instead.</p>
        @elseif ($type === 'results')
            <p class="mt-3 text-sm text-gray-600">For earlier terms of this session (for example first term, if you start using FigureEdu in second term). Put each subject's total CA and exam score; FigureEdu shares the CA across your CA columns, works out totals, grades and positions, and publishes the results as history so third-term reports and promotion include them. Students must already be in their classes. Importing the same term again replaces those scores.</p>
        @endif
    </x-card>

    <x-card title="2. Upload the filled file" subtitle="Every row is checked first. If any row has a problem, nothing is saved and the problems are listed below.">
        <form method="POST" action="{{ route('imports.store', $type) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
            @csrf
            <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="text-sm">
            <x-primary-button>Check and import</x-primary-button>
        </form>
        <x-input-error :messages="$errors->get('file')" class="mt-2" />
    </x-card>

    @isset($rowErrors)
        <x-card title="Nothing was imported" subtitle="Fix these rows in your file and upload it again.">
            <x-table :headers="['Row', 'Problem']">
                @foreach ($rowErrors as $row => $messages)
                    @foreach ($messages as $message)
                        <tr><td class="p-3 align-top whitespace-nowrap">{{ $row ?: '—' }}</td><td class="p-3 text-red-700">{{ $message }}</td></tr>
                    @endforeach
                @endforeach
            </x-table>
        </x-card>
    @endisset
</x-page>
