@php($m = fn ($k) => \App\Support\Money::format((int) $k))
<x-page title="Loans and salary advances">
    @include('payroll._nav')
    <x-card title="Record a loan or advance" subtitle="It is recovered from salary each month until the balance is cleared.">
        <form method="POST" action="{{ route('payroll.loans.store') }}" class="grid gap-3 sm:grid-cols-6 items-end">@csrf
            <x-select name="staff_id" label="Staff" :options="$staff" placeholder="Choose…" class="sm:col-span-2" required />
            <x-select name="kind" label="Type" :options="\App\Models\StaffLoan::KINDS" />
            <x-field name="amount" label="Amount (₦)" required inputmode="decimal" />
            <x-field name="monthly" label="Recover each month (₦)" required inputmode="decimal" />
            <x-field name="note" label="Note" />
            <div><x-primary-button>Record</x-primary-button></div>
        </form>
    </x-card>
    <x-table :headers="['Staff', 'Type', 'Amount', 'Each month', 'Balance', 'Status', '']">
        @forelse ($loans as $l)
            <tr>
                <td class="p-3 font-medium">{{ $l->staff->fullName() }}<br><span class="text-xs text-gray-500">{{ $l->note }}</span></td>
                <td class="p-3">{{ \App\Models\StaffLoan::KINDS[$l->kind] }}</td>
                <td class="p-3">{{ $m($l->amount_kobo) }}</td>
                <td class="p-3">{{ $m($l->monthly_kobo) }}</td>
                <td class="p-3 font-medium">{{ $m($l->balance_kobo) }}</td>
                <td class="p-3">{{ ucfirst($l->status) }}</td>
                <td class="p-3">@if ($l->status === 'active')<form method="POST" action="{{ route('payroll.loans.clear', $l) }}" onsubmit="return confirm('Mark as fully repaid?')">@csrf<button class="text-sm text-indigo-700 underline">Mark cleared</button></form>@endif</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">No loans or advances.</td></tr>
        @endforelse
    </x-table>
</x-page>
