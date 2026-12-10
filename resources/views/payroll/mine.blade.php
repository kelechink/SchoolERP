@php($m = fn ($k) => \App\Support\Money::format((int) $k))
<x-page title="My payslips" width="max-w-3xl">
    <x-table :headers="['Month', 'Gross', 'Deductions', 'Net pay', '']">
        @forelse ($slips as $s)
            <tr>
                <td class="p-3 font-medium">{{ $s->run->label() }}</td>
                <td class="p-3">{{ $m($s->gross_kobo) }}</td>
                <td class="p-3">{{ $m($s->deductions_kobo) }}</td>
                <td class="p-3 font-medium">{{ $m($s->net_kobo) }}</td>
                <td class="p-3"><a class="text-indigo-700 underline" href="{{ route('payslips.show', $s) }}" target="_blank">Download</a></td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No payslips yet. They appear here once the school pays the month's salaries.</td></tr>
        @endforelse
    </x-table>
    @if ($loans->isNotEmpty())
        <x-card title="My loans and advances">
            <ul class="text-sm space-y-1">@foreach ($loans as $l)<li>{{ \App\Models\StaffLoan::KINDS[$l->kind] }} of {{ $m($l->amount_kobo) }}: {{ $m($l->balance_kobo) }} left ({{ $m($l->monthly_kobo) }} a month)</li>@endforeach</ul>
        </x-card>
    @endif
</x-page>
