@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Store orders">
    @include('inventory._nav')
    <form method="GET" class="flex flex-wrap items-end gap-3">
        <x-select name="status" label="Show" :options="['open' => 'Open (to pay or collect)', 'uncollected' => 'Paid, not collected after 14 days', 'all' => 'All'] + \App\Models\StoreOrder::STATUSES" :value="$status" />
        <x-field name="q" label="Pickup code, order no. or student" :value="request('q')" />
        <x-primary-button>Show</x-primary-button>
    </form>
    <x-table :headers="['Order', 'Student', 'Placed', 'Amount', 'Payment', 'Status']">
        @forelse ($orders as $o)
            <tr>
                <td class="p-3"><a href="{{ route('store.orders.show', $o) }}" class="font-medium text-indigo-700 underline">{{ $o->number }}</a><span class="block text-xs text-gray-500">{{ $o->channel === 'counter' ? 'Counter sale' : 'Parent portal' }}</span></td>
                <td class="p-3">{{ $o->student?->fullName() ?? '–' }}</td>
                <td class="p-3">{{ $o->created_at->timezone(config('figureedu.timezone'))->format('j M, g:ia') }}</td>
                <td class="p-3">{{ $m($o->total_kobo) }}</td>
                <td class="p-3">{{ \App\Models\StoreOrder::METHODS[$o->payment_method] ?? $o->payment_method }}</td>
                <td class="p-3">{{ $o->statusLabel() }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-3 text-gray-500">No orders.</td></tr>
        @endforelse
    </x-table>
    {{ $orders->links() }}
</x-page>
