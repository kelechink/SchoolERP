@php($m = fn ($k) => \App\Support\Money::format((int) $k))
@php($badge = ['draft' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-sky-100 text-sky-800', 'paid' => 'bg-green-100 text-green-800'])
<x-page title="Payroll">
    @include('payroll._nav')
    <div class="grid gap-4 sm:grid-cols-3">
        <x-card><p class="text-sm text-gray-500">Staff on the payroll</p><p class="text-2xl font-semibold">{{ $onPayroll }}</p>
            @if ($noSalary)<p class="text-sm text-amber-700"><a class="underline" href="{{ route('payroll.salaries') }}">{{ $noSalary }} active staff have no salary set</a></p>@endif</x-card>
        <x-card class="sm:col-span-2" title="Calculate a month's payroll" subtitle="Uses each salary, lateness and absences from the staff attendance sheet, pension, PAYE, and loan repayments. You can recalculate it until it is approved.">
            <form method="POST" action="{{ route('payroll.prepare') }}" class="flex flex-wrap items-end gap-3">@csrf
                <x-field name="month" label="Month" type="month" :value="$next->format('Y-m')" required />
                <x-primary-button>Calculate payroll</x-primary-button>
            </form>
        </x-card>
    </div>

    <x-table :headers="['Month', 'Staff', 'Gross', 'Deductions', 'Net pay', 'Status']">
        @forelse ($runs as $run)
            <tr>
                <td class="p-3 font-medium"><a class="text-indigo-700 underline" href="{{ route('payroll.show', $run) }}">{{ $run->label() }}</a></td>
                <td class="p-3">{{ $run->payslips_count }}</td>
                <td class="p-3">{{ $m($run->gross_kobo) }}</td>
                <td class="p-3">{{ $m($run->deductions_kobo) }}</td>
                <td class="p-3 font-medium">{{ $m($run->net_kobo) }}</td>
                <td class="p-3"><span class="rounded-full px-2 py-0.5 text-xs {{ $badge[$run->status] }}">{{ ucfirst($run->status) }}</span></td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-3 text-gray-500">No payroll yet. Set salaries first, then calculate this month's payroll.</td></tr>
        @endforelse
    </x-table>

    @can('payroll.approve')
        @php($s = $currentSchool)
        <x-card title="Deduction rules" subtitle="Only the proprietor can change these. They apply to the next payroll calculated.">
            <form method="POST" action="{{ route('payroll.settings') }}" class="grid gap-3 sm:grid-cols-4 items-end">@csrf @method('PUT')
                <x-field name="late_deduction" label="Deduction per day late (₦)" :value="\App\Support\Money::naira((int) $s->setting('payroll.late_deduction_kobo'))" help="0 to switch off" />
                <x-field name="pension_percent" label="Employee pension (%)" type="number" step="0.5" :value="$s->setting('payroll.pension_percent')" />
                <label class="inline-flex items-center gap-2 text-sm pb-2"><input type="hidden" name="deduct_absence" value="0"><input type="checkbox" name="deduct_absence" value="1" class="rounded border-gray-300" @checked($s->setting('payroll.deduct_absence'))> Deduct a day's pay for each unexplained absence</label>
                <div><x-primary-button>Save rules</x-primary-button></div>
            </form>
            <p class="mt-3 text-xs text-gray-500">PAYE uses the Nigeria Tax Act 2025 bands (first ₦800,000 a year tax-free, then 15% to 25%), after pension. Please confirm with your tax adviser.</p>
        </x-card>
    @endcan
</x-page>
