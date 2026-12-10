@php($m = fn ($k) => \App\Support\Money::format((int) $k))
<x-page title="Salaries">
    @include('payroll._nav')
    <x-table :headers="array_filter(['Staff', 'Job', 'Basic', 'Allowances', 'Monthly gross', auth()->user()->can('staff.bank') ? 'Bank account' : null, ''])">
        @foreach ($staff as $s)
            <tr>
                <td class="p-3 font-medium">{{ $s->fullName() }}<br><span class="text-xs text-gray-500">{{ $s->staff_no }}</span></td>
                <td class="p-3">{{ $s->job_title ?? '—' }}</td>
                <td class="p-3">{{ $s->pay ? $m($s->pay->basic_kobo) : '—' }}</td>
                <td class="p-3">{{ $s->pay ? $m($s->pay->allowancesKobo()) : '—' }}</td>
                <td class="p-3 font-medium">{{ $s->pay?->basic_kobo ? $m($s->pay->grossKobo()) : 'Not set' }}</td>
                @can('staff.bank')<td class="p-3">{{ $s->pay?->bank_name }} {{ $s->pay?->maskedAccount() ?? '—' }}</td>@endcan
                <td class="p-3"><a class="text-indigo-700 underline" href="{{ route('payroll.salary.edit', $s) }}">{{ $s->pay ? 'Edit' : 'Set salary' }}</a></td>
            </tr>
        @endforeach
    </x-table>
</x-page>
