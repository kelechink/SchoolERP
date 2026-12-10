@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Debtors" width="max-w-6xl">
    @include('fees._tabs')
    <x-card>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-select name="class" label="Class" :options="$classes->pluck('name', 'id')->all()" placeholder="All classes" :value="request('class')" data-autosubmit />
            <x-button-link variant="secondary" :href="route('fees.debtors.export', request()->only('class'))">Excel</x-button-link>
            @can('imports.run') @can('fees.manage')<x-button-link variant="secondary" :href="route('imports.create', 'balances')">Import opening balances</x-button-link>@endcan @endcan
        </form>
        <p class="mt-3 text-sm">{{ $rows->count() }} student(s) owe a total of <strong>{{ $m($total) }}</strong>.</p>
    </x-card>
    <x-table :headers="['Student', 'Class', 'Balance', 'Overdue instalments', 'Parent']">
        @forelse ($rows as $r)
            @php($g = $r['student']->guardians->first())
            <tr>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('fees.students.show', $r['student']) }}">{{ $r['student']->fullName() }}</a></td>
                <td class="p-3">{{ $r['arm'] }}</td>
                <td class="p-3 text-right font-medium">{{ $m($r['balance']) }}</td>
                <td class="p-3 text-right {{ $r['overdue'] ? 'text-red-700' : '' }}">{{ $r['overdue'] ? $m($r['overdue']) : '–' }}</td>
                <td class="p-3">{{ $g?->name }}<br><span class="text-xs text-gray-500">{{ $g?->phone }}</span></td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">Nobody owes fees. 🎉</td></tr>
        @endforelse
    </x-table>
</x-page>
