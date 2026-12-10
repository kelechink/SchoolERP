<x-page title="FigureEdu billing" width="max-w-4xl">
    <x-card title="{{ config('figureedu.plans.'.$school->plan.'.name') }} plan">
        <p class="text-sm text-gray-700">
            {{ \App\Support\Money::format($quote['price_per_student_kobo']) }} per active student per term.
            With {{ number_format($quote['student_count']) }} students today, a term comes to {{ \App\Support\Money::format($quote['amount_kobo']) }}@if ($quote['discount_kobo']) after discounts of {{ \App\Support\Money::format($quote['discount_kobo']) }}@endif.@if ($quote['group_student_count'] ?? null) Priced on your group's {{ number_format($quote['group_student_count']) }} students across all campuses.@endif
            @foreach ($quote['addons'] ?? [] as $a) Includes {{ $a['name'] }}: {{ $a['quantity'] }} × {{ \App\Support\Money::format($a['unit_kobo']) }}.@endforeach
        </p>
        @if ($school->isReadOnly())
            <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-800">Your school is read-only because an invoice is more than {{ config('figureedu.billing.read_only_after_days') }} days overdue. Paying it restores full access straight away.</p>
        @endif
    </x-card>

    <x-table :headers="['Invoice', 'Period', 'Students', 'Amount', 'Due', 'Status', '']">
        @forelse ($invoices as $inv)
            <tr>
                <td class="p-3 font-medium">{{ $inv->number }}</td>
                <td class="p-3">{{ $inv->period }}</td>
                <td class="p-3">{{ number_format($inv->student_count) }}</td>
                <td class="p-3">{{ \App\Support\Money::format($inv->amount_kobo) }}</td>
                <td class="p-3 {{ $inv->daysOverdue() ? 'text-red-700' : '' }}">{{ $inv->due_on->format('j M Y') }}{{ $inv->daysOverdue() ? ' ('.$inv->daysOverdue().' days late)' : '' }}</td>
                <td class="p-3">{{ $inv->status === 'paid' ? 'Paid '.$inv->paid_at->format('j M Y') : ucfirst($inv->status) }}</td>
                <td class="p-3 text-right">
                    @if ($inv->status === 'unpaid')
                        <form method="POST" action="{{ route('billing.pay', $inv->ulid) }}">@csrf<x-primary-button>Pay now</x-primary-button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">No invoices yet.</td></tr>
        @endforelse
    </x-table>
</x-page>
