@php($m = fn ($k) => \App\Support\Money::format((int) $k))
<x-page :title="$run->label().' payroll'">
    @include('payroll._nav')
    <x-input-error :messages="$errors->get('run')" />
    <div class="grid gap-4 sm:grid-cols-4">
        <x-card><p class="text-sm text-gray-500">Gross pay</p><p class="text-2xl font-semibold">{{ $m($run->gross_kobo) }}</p><p class="text-sm text-gray-500">{{ $slips->count() }} staff</p></x-card>
        <x-card><p class="text-sm text-gray-500">Deductions</p><p class="text-2xl font-semibold">{{ $m($run->deductions_kobo) }}</p>
            <p class="text-xs text-gray-500">@foreach ($byKind as $kind => $sum){{ ['paye' => 'PAYE', 'loan' => 'Loans'][$kind] ?? ucfirst($kind) }} {{ $m($sum) }}@if (! $loop->last) · @endif @endforeach</p></x-card>
        <x-card><p class="text-sm text-gray-500">Net pay to banks</p><p class="text-2xl font-semibold">{{ $m($run->net_kobo) }}</p></x-card>
        <x-card><p class="text-sm text-gray-500">Fees received this month</p><p class="text-2xl font-semibold">{{ $m($income) }}</p>
            <p class="text-sm {{ $income && $run->gross_kobo > $income ? 'text-red-700' : 'text-gray-500' }}">Salary cost is {{ $income ? round($run->gross_kobo / $income * 100) : '—' }}% of fee income</p></x-card>
    </div>

    <x-card>
        <div class="flex flex-wrap items-center gap-3">
            @if ($run->status === 'draft')
                <p class="text-sm text-amber-800 grow">Draft, calculated by {{ $run->preparer?->name ?? 'staff' }}. The proprietor must approve it before anyone is paid.</p>
                <form method="POST" action="{{ route('payroll.prepare') }}">@csrf<input type="hidden" name="month" value="{{ $run->month->format('Y-m') }}"><x-secondary-button type="submit">Recalculate</x-secondary-button></form>
                @can('payroll.approve')<form method="POST" action="{{ route('payroll.approve', $run) }}">@csrf<x-primary-button>Approve payroll</x-primary-button></form>@endcan
            @elseif ($run->status === 'approved')
                <p class="text-sm text-sky-800 grow">Approved by {{ $run->approver?->name }} on {{ $run->approved_at->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}. Pay it through your bank, then mark it paid.</p>
                @can('staff.bank')<x-button-link :href="route('payroll.bank', $run)">Download bank schedule (CSV)</x-button-link>@endcan
                @can('payroll.approve')<form method="POST" action="{{ route('payroll.reopen', $run) }}">@csrf<x-secondary-button type="submit">Return to draft</x-secondary-button></form>@endcan
                <form method="POST" action="{{ route('payroll.paid', $run) }}" onsubmit="return confirm('Mark this payroll paid? Staff will be told their payslips are ready.')">@csrf<x-primary-button>Mark paid and send payslips</x-primary-button></form>
            @else
                <p class="text-sm text-green-800 grow">Paid on {{ $run->paid_at->timezone(config('figureedu.timezone'))->format('j M Y') }}. Payslips sent to staff.</p>
                @can('staff.bank')<x-button-link :href="route('payroll.bank', $run)">Bank schedule (CSV)</x-button-link>@endcan
            @endif
        </div>
    </x-card>

    <x-table :headers="['Staff', 'Basic', 'Allowances', 'Gross', 'Deductions', 'Net pay', '']">
        @foreach ($slips as $s)
            <tr class="align-top">
                <td class="p-3"><span class="font-medium">{{ $s->staff->fullName() }}</span><br><span class="text-xs text-gray-500">{{ $s->staff->department?->name }}</span></td>
                <td class="p-3">{{ $m($s->basic_kobo) }}</td>
                <td class="p-3">{{ $m(collect($s->allowances)->sum('kobo')) }}</td>
                <td class="p-3">{{ $m($s->gross_kobo) }}</td>
                <td class="p-3">{{ $m($s->deductions_kobo) }}
                    <ul class="text-xs text-gray-500">@foreach ($s->deductions ?? [] as $d)<li>{{ $d['name'] }}: {{ $m($d['kobo']) }}</li>@endforeach</ul></td>
                <td class="p-3 font-medium">{{ $m($s->net_kobo) }}</td>
                <td class="p-3"><a class="text-indigo-700 underline text-sm" href="{{ route('payslips.show', $s) }}" target="_blank">Payslip</a></td>
            </tr>
        @endforeach
    </x-table>
</x-page>
