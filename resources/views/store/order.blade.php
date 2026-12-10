@php($m = fn ($k) => \App\Support\Money::format($k))
@php($u = auth()->user())
<x-page :title="'Order '.$order->number">
    @include('inventory._nav')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card :title="$order->statusLabel()" :subtitle="($order->student?->fullName() ?? 'No student').' · '.(\App\Models\StoreOrder::METHODS[$order->payment_method] ?? $order->payment_method).($order->paid_at ? ' · paid '.$order->paid_at->timezone(config('figureedu.timezone'))->format('j M, g:ia') : '')">
                <form method="POST" action="{{ route('store.orders.collect', $order) }}">@csrf
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-gray-500"><tr><th class="p-2">Item</th><th class="p-2">Ordered</th><th class="p-2">Collected</th><th class="p-2">Price</th>@if ($order->canCollect() && $u->can('store.pickup'))<th class="p-2">Hand over now</th>@endif</tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($order->items as $i)
                                <tr>
                                    <td class="p-2">{{ $i->description }}<span class="block text-xs text-gray-500">{{ $i->variant->on_hand }} on the shelf</span></td>
                                    <td class="p-2">{{ $i->quantity }}</td><td class="p-2">{{ $i->collected_quantity }}</td><td class="p-2">{{ $m($i->unit_price_kobo * $i->quantity) }}</td>
                                    @if ($order->canCollect() && $u->can('store.pickup'))
                                        <td class="p-2"><input type="number" name="quantities[{{ $i->id }}]" min="0" max="{{ $i->remaining() }}" value="{{ min($i->remaining(), $i->variant->on_hand) }}" class="w-20 rounded-md border-gray-300 text-sm"></td>
                                    @endif
                                </tr>
                            @endforeach
                            <tr class="font-semibold"><td class="p-2" colspan="3">Total</td><td class="p-2">{{ $m($order->total_kobo) }}</td></tr>
                        </tbody>
                    </table>
                    @if ($order->canCollect() && $u->can('store.pickup'))<div class="mt-3"><x-primary-button>Hand over</x-primary-button> <span class="text-xs text-gray-500">Anything not handed over stays on the order.</span></div>@endif
                </form>
            </x-card>

            @if ($order->pickups->isNotEmpty())
                <x-card title="Collections">
                    <ul class="text-sm">@foreach ($order->pickups as $p)<li>{{ $p->collected_at->timezone(config('figureedu.timezone'))->format('j M, g:ia') }}: {{ collect($p->items)->sum('quantity') }} item(s), handed over by {{ $p->user->name }}{{ $p->client_id ? ' (scanned offline)' : '' }}</li>@endforeach</ul>
                </x-card>
            @endif
        </div>

        <div class="space-y-6">
            <x-card title="Pickup code">
                <img src="{{ $qr }}" alt="QR code for {{ $order->pickup_code }}" class="mx-auto h-40 w-40">
                <p class="mt-2 text-center font-mono text-xl tracking-widest">{{ $order->pickup_code }}</p>
            </x-card>
            @if (in_array($order->status, ['reserved', 'cancelled'], true) && ! $order->isPaid() && $u->can('store.pickup'))
                <x-card title="Take payment" :subtitle="$order->status === 'reserved' ? 'Held until '.$order->reserved_until?->timezone(config('figureedu.timezone'))->format('j M, g:ia') : 'The hold ran out; paying holds the stock again if it is still there.'">
                    <form method="POST" action="{{ route('store.orders.payment', $order) }}" class="space-y-3">@csrf
                        <x-select name="method" label="Paid by" :options="['cash' => 'Cash', 'pos' => 'POS', 'transfer' => 'Bank transfer']" />
                        <x-primary-button>Record {{ $m($order->total_kobo) }} paid</x-primary-button>
                    </form>
                </x-card>
            @endif
            @if (in_array($order->status, ['pending', 'reserved'], true) && $u->can('store.pickup'))
                <x-card title="Cancel">
                    <form method="POST" action="{{ route('store.orders.cancel', $order) }}" class="space-y-3">@csrf<x-field name="reason" label="Reason" required /><x-danger-button>Cancel order</x-danger-button></form>
                </x-card>
            @endif
            @if ($order->isPaid() && ! in_array($order->status, ['refunded'], true) && $order->payment_method !== 'invoice' && $u->canAny(['store.pickup', 'inventory.manage', 'inventory.approve']))
                <x-card title="Refund" subtitle="Needs the bursar's approval.">
                    <form method="POST" action="{{ route('store.orders.refund', $order) }}" class="space-y-3">@csrf
                        <x-field name="reason" label="Reason" required />
                        @if ($order->items->sum('collected_quantity'))<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="returned" value="1" class="rounded border-gray-300"> Collected items were brought back</label>@endif
                        <x-secondary-button type="submit">Ask for a refund</x-secondary-button>
                    </form>
                </x-card>
            @endif
            @if ($requests->isNotEmpty())
                <x-card title="Requests">
                    <ul class="text-sm">@foreach ($requests as $r)<li>{{ \App\Models\InventoryRequest::KINDS[$r->kind] }}: {{ $r->status }} <span class="text-xs text-gray-500">({{ $r->requester?->name }}{{ $r->decider ? ', decided by '.$r->decider->name : '' }})</span></li>@endforeach</ul>
                </x-card>
            @endif
        </div>
    </div>
</x-page>
