@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Stock movements">
    @include('inventory._nav')
    <p class="text-sm text-gray-600">Every change to stock, newest first{{ $variant ? ', for '.$variant->name() : '' }}{{ $delivery ? ', for one delivery' : '' }}{{ request('type') ? ', type: '.(\App\Models\StockMovement::TYPES[request('type')] ?? request('type')) : '' }}.
        @if (request()->query())<a href="{{ route('inventory.movements') }}" class="text-indigo-700 underline">Show all</a>@endif</p>
    <x-table :headers="['When', 'Item', 'Type', 'Change', 'On hand after', 'Unit cost', 'Details', 'By']">
        @forelse ($movements as $mv)
            <tr>
                <td class="p-3 whitespace-nowrap">{{ $mv->created_at->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}</td>
                <td class="p-3">{{ $mv->variant->name() }}</td>
                <td class="p-3">{{ \App\Models\StockMovement::TYPES[$mv->type] }}</td>
                <td class="p-3 font-medium {{ $mv->quantity < 0 ? 'text-red-700' : 'text-green-700' }}">{{ $mv->quantity > 0 ? '+' : '' }}{{ $mv->quantity }}</td>
                <td class="p-3">{{ $mv->on_hand_after }}</td>
                <td class="p-3">{{ $m($mv->unit_cost_kobo) }}</td>
                <td class="p-3 text-gray-600">
                    @if ($mv->order)<a href="{{ route('store.orders.show', $mv->order) }}" class="text-indigo-700 underline">{{ $mv->order->number }}</a>@endif
                    {{ $mv->delivery?->supplier?->name }} {{ $mv->department?->name }} {{ $mv->staff?->fullName() }} {{ $mv->reason }}
                </td>
                <td class="p-3">{{ $mv->user?->name }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="p-3 text-gray-500">No movements.</td></tr>
        @endforelse
    </x-table>
    {{ $movements->links() }}
</x-page>
