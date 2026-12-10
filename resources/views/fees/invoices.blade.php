@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Invoices" width="max-w-7xl">
    @include('fees._tabs')
    <x-card>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-select name="term" label="Term" :options="$terms->mapWithKeys(fn ($t) => [$t->ulid => $t->label()])->all()" :value="$term->ulid" />
            <x-select name="class" label="Class" :options="$classes->pluck('name', 'id')->all()" placeholder="All classes" :value="request('class')" />
            <x-select name="status" label="Status" :options="['open' => 'Open', 'paid' => 'Paid', 'carried' => 'Carried forward']" placeholder="Any" :value="request('status')" />
            <x-field name="q" label="Search" :value="request('q')" />
            <x-secondary-button type="submit">Filter</x-secondary-button>
        </form>
        @can('fees.manage')
            <form method="POST" action="{{ route('fees.invoices.generate') }}" data-tour="generate-invoices" class="mt-4 pt-4 border-t flex flex-wrap items-end gap-2">
                @csrf <input type="hidden" name="term" value="{{ $term->ulid }}">
                <x-select name="class" label="Raise invoices for" :options="$classes->pluck('name', 'id')->all()" placeholder="Every class" />
                <x-field name="due_on" label="Due date" type="date" />
                <x-primary-button>Generate invoices</x-primary-button>
                <p class="text-xs text-gray-500 w-full">Students who already have an invoice for {{ $term->name }} are skipped. Unpaid balances from earlier terms are brought forward.</p>
            </form>
        @endcan
    </x-card>

    <x-table data-tour="invoice-list" :headers="['Invoice', 'Student', 'Total', 'Discount', 'Paid', 'Balance', 'Status']">
        @forelse ($invoices as $inv)
            <tr>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('fees.invoices.show', $inv) }}">{{ $inv->number }}</a></td>
                <td class="p-3">{{ $inv->student->fullName() }}<br><span class="text-xs text-gray-500">{{ $inv->student->admission_no }}</span></td>
                <td class="p-3 text-right">{{ $m($inv->totalKobo()) }}</td>
                <td class="p-3 text-right">{{ $m($inv->discountKobo()) }}</td>
                <td class="p-3 text-right">{{ $m($inv->paidKobo()) }}</td>
                <td class="p-3 text-right font-medium">{{ $inv->status === 'open' ? $m($inv->balanceKobo()) : '–' }}</td>
                <td class="p-3">{{ ['open' => 'Open', 'paid' => 'Paid', 'carried' => 'Carried forward'][$inv->status] ?? $inv->status }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">No invoices for this term yet.</td></tr>
        @endforelse
    </x-table>
    {{ $invoices->links() }}
</x-page>
