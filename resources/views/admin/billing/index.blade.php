<x-page title="School billing">
    <div class="flex flex-wrap gap-4 text-sm">
        <span>Unpaid: <strong>{{ \App\Support\Money::format($unpaidKobo) }}</strong></span>
        <a class="text-indigo-700 underline" href="{{ route('admin.billing.index', ['status' => 'overdue']) }}">{{ $overdueCount }} overdue</a>
        <a class="text-indigo-700 underline" href="{{ route('admin.billing.index') }}">All</a>
    </div>
    <x-card title="Raise term invoices" subtitle="One invoice per active school: active students × plan price, less the founding-school discount. Schools already invoiced for the period are skipped.">
        <form method="POST" action="{{ route('admin.billing.generate') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <x-field name="period" label="Period" placeholder="2026/2027 Second Term" />
            <x-field name="due_on" label="Due" type="date" :value="today()->addDays(config('figureedu.billing.due_days'))->toDateString()" />
            <x-primary-button>Raise invoices</x-primary-button>
        </form>
    </x-card>
    <x-table :headers="['Invoice', 'School', 'Period', 'Students', 'Amount', 'Due', 'Status', '']">
        @forelse ($invoices as $inv)
            <tr>
                <td class="p-3 font-medium">{{ $inv->number }}</td>
                <td class="p-3">{{ $inv->school->name }} @if ($inv->school->isReadOnly())<span class="text-xs text-amber-700">(read-only)</span>@endif</td>
                <td class="p-3">{{ $inv->period }}</td>
                <td class="p-3">{{ number_format($inv->student_count) }}</td>
                <td class="p-3">{{ \App\Support\Money::format($inv->amount_kobo) }}</td>
                <td class="p-3 {{ $inv->daysOverdue() ? 'text-red-700' : '' }}">{{ $inv->due_on->format('j M Y') }}{{ $inv->daysOverdue() ? ' ('.$inv->daysOverdue().'d late)' : '' }}</td>
                <td class="p-3">{{ ucfirst($inv->status) }}{{ $inv->paid_at ? ' '.$inv->paid_at->format('j M') : '' }}</td>
                <td class="p-3">
                    @if ($inv->status === 'unpaid')
                        <form method="POST" action="{{ route('admin.billing.paid', $inv) }}" class="flex gap-2">
                            @csrf
                            <x-text-input name="reference" placeholder="Transfer ref" class="w-32 text-xs" required />
                            <x-secondary-button type="submit">Paid</x-secondary-button>
                        </form>
                        <form method="POST" action="{{ route('admin.billing.void', $inv) }}" class="mt-1">@csrf<button class="text-xs text-red-700 hover:underline" onclick="return confirm('Void {{ $inv->number }}?')">Void</button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="p-3 text-gray-500">No invoices yet.</td></tr>
        @endforelse
    </x-table>
    {{ $invoices->links() }}
</x-page>
