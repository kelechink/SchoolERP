@php($m = fn ($k) => \App\Support\Money::format((int) $k))
<x-page title="Suppliers">
    @include('inventory._nav')
    <div class="grid gap-4 sm:grid-cols-3">
        <x-card><p class="text-sm text-gray-500">Suppliers</p><p class="text-2xl font-semibold">{{ $suppliers->count() }}</p></x-card>
        <x-card><p class="text-sm text-gray-500">Bought from them (all time)</p><p class="text-2xl font-semibold">{{ $m($totals['supplied']) }}</p><p class="text-sm text-gray-500">{{ $m($totals['paid']) }} paid</p></x-card>
        <x-card><p class="text-sm text-gray-500">Still owed</p><p class="text-2xl font-semibold {{ $totals['supplied'] > $totals['paid'] ? 'text-red-700' : '' }}">{{ $m($totals['supplied'] - $totals['paid']) }}</p><p class="text-sm text-gray-500">to {{ $totals['owing'] }} supplier(s)</p></x-card>
    </div>

    <x-table :headers="['Supplier', 'Phone', 'Deliveries', 'Last delivery', 'Supplied', 'Paid', 'Still owed']">
        @forelse ($suppliers as $s)
            <tr>
                <td class="p-3 font-medium"><a href="{{ route('inventory.suppliers.show', $s) }}" class="text-indigo-700 underline">{{ $s->name }}</a></td>
                <td class="p-3">{{ $s->phone }}</td>
                <td class="p-3">{{ $s->deliveries_count }}</td>
                <td class="p-3">{{ $s->last_delivery ? \Illuminate\Support\Carbon::parse($s->last_delivery)->format('j M Y') : '–' }}</td>
                <td class="p-3">{{ $m($s->supplied_kobo) }}</td>
                <td class="p-3">{{ $m($s->paid_kobo) }}</td>
                <td class="p-3 {{ $s->supplied_kobo > $s->paid_kobo ? 'font-medium text-red-700' : '' }}">{{ $m($s->supplied_kobo - $s->paid_kobo) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">No suppliers yet.</td></tr>
        @endforelse
    </x-table>

    @can('inventory.manage')
        <x-card title="Add a supplier">
            <form method="POST" action="{{ route('inventory.suppliers.store') }}" class="grid gap-3 sm:grid-cols-4">@csrf
                <x-field name="name" label="Name" required />
                <x-field name="phone" label="Phone" />
                <x-field name="email" label="Email" type="email" />
                <x-field name="notes" label="Notes (what they supply, bank details)" />
                <div><x-primary-button>Add supplier</x-primary-button></div>
            </form>
        </x-card>
    @endcan
</x-page>
