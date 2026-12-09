@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page :title="'Invoice '.$invoice->number" width="max-w-5xl">
    <x-slot name="actions">
        <x-button-link variant="secondary" :href="route('fees.invoices.pdf', $invoice)">PDF</x-button-link>
        <x-button-link variant="secondary" :href="route('fees.students.show', $invoice->student)">Student's fees</x-button-link>
    </x-slot>
    <x-card>
        <p class="text-sm">{{ $invoice->student->fullName() }} ({{ $invoice->student->admission_no }}) · {{ $invoice->term->label() }}
            · Due {{ $invoice->due_on?->format('j M Y') ?? '–' }} · <strong>{{ ucfirst($invoice->status) }}</strong></p>
        @if ($invoice->status === 'carried')<p class="text-sm text-amber-700 mt-1">The unpaid balance was brought forward to a later invoice.</p>@endif
    </x-card>

    <x-table :headers="['Item', 'Amount', 'Discount', 'Paid', 'Balance']">
        @foreach ($invoice->lines as $line)
            <tr><td class="p-3">{{ $line->description }}</td><td class="p-3 text-right">{{ $m($line->amount_kobo) }}</td><td class="p-3 text-right">{{ $m($line->discount_kobo) }}</td>
                <td class="p-3 text-right">{{ $m($line->paid_kobo) }}</td><td class="p-3 text-right">{{ $m($line->balanceKobo()) }}</td></tr>
        @endforeach
        <tr class="font-medium bg-gray-50"><td class="p-3">Total</td><td class="p-3 text-right">{{ $m($invoice->totalKobo()) }}</td><td class="p-3 text-right">{{ $m($invoice->discountKobo()) }}</td>
            <td class="p-3 text-right">{{ $m($invoice->paidKobo()) }}</td><td class="p-3 text-right">{{ $m($invoice->balanceKobo()) }}</td></tr>
    </x-table>

    @if ($payLink)
        <x-card title="Pay link" subtitle="Send this to the parent. It opens a page where they can pay all or part of the balance online.">
            <input readonly value="{{ $payLink }}" aria-label="Pay link" class="w-full border-gray-300 rounded-md text-xs" onclick="this.select()">
        </x-card>
    @endif

    @if ($invoice->status === 'open')
        @can('fees.manage')
            <x-card title="Instalment plan" subtitle="Optional. Amounts must add up to the balance. Leave all rows empty to remove the plan.">
                <form method="POST" action="{{ route('fees.invoices.instalments', $invoice) }}" class="space-y-2" x-data="{ rows: {{ Js::from($invoice->instalments->map(fn ($i) => ['due_on' => $i->due_on->toDateString(), 'amount' => \App\Support\Money::naira($i->amount_kobo)])->values()) }} }">
                    @csrf @method('PUT')
                    <template x-for="(row, i) in rows" :key="i">
                        <div class="flex gap-2">
                            <input type="date" :name="'instalments[' + i + '][due_on]'" x-model="row.due_on" class="border-gray-300 rounded-md text-sm" aria-label="Due date">
                            <input :name="'instalments[' + i + '][amount]'" x-model="row.amount" placeholder="Amount (₦)" class="border-gray-300 rounded-md text-sm" aria-label="Amount">
                            <button type="button" @click="rows.splice(i, 1)" class="text-sm text-red-700">Remove</button>
                        </div>
                    </template>
                    <x-input-error :messages="$errors->get('instalments')" />
                    <div class="flex gap-2">
                        <x-secondary-button type="button" @click="rows.push({ due_on: '', amount: '' })">Add instalment</x-secondary-button>
                        <x-primary-button>Save plan</x-primary-button>
                    </div>
                </form>
            </x-card>
            @if ($invoice->paidKobo() === 0)
                <x-card title="Void this invoice">
                    <form method="POST" action="{{ route('fees.invoices.void', $invoice) }}" class="flex flex-wrap items-end gap-2" onsubmit="return confirm('Void this invoice?')">
                        @csrf @method('DELETE')
                        <x-field name="reason" label="Reason" required class="flex-1" />
                        <x-danger-button>Void</x-danger-button>
                    </form>
                </x-card>
            @endif
        @endcan
    @elseif ($invoice->instalments->isNotEmpty())
        <x-card title="Instalment plan">
            <ul class="text-sm">@foreach ($invoice->instalments as $i)<li>{{ $i->due_on->format('j M Y') }}: {{ $m($i->amount_kobo) }}</li>@endforeach</ul>
        </x-card>
    @endif

    @if ($allocations->isNotEmpty())
        <x-card title="Payments applied">
            <ul class="text-sm space-y-1">
                @foreach ($allocations->groupBy('payment_id') as $group)
                    @php($p = $group->first()->payment)
                    <li>{{ $p->paid_at?->format('j M Y') }} · {{ \App\Models\Payment::METHODS[$p->method] ?? $p->method }} · {{ $m($group->sum('amount_kobo')) }} · <a class="text-indigo-700 underline" href="{{ route('fees.payments.receipt', $p) }}">{{ $p->receipt_no }}</a></li>
                @endforeach
            </ul>
        </x-card>
    @endif
</x-page>
