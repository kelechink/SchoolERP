@php($m = fn ($k) => \App\Support\Money::format($k))
<x-portal :title="'Order '.$order->number">
    <section class="bg-white rounded-lg shadow-sm p-4 space-y-2">
        <p class="font-medium">{{ $order->statusLabel() }}</p>
        <p class="text-sm text-gray-600">For {{ $order->student?->first_name }} · {{ \App\Models\StoreOrder::METHODS[$order->payment_method] ?? $order->payment_method }}</p>
        @if ($qr)
            <img src="{{ $qr }}" alt="Pickup QR code" class="mx-auto h-48 w-48">
            <p class="text-center font-mono text-2xl tracking-widest">{{ $order->pickup_code }}</p>
            <p class="text-center text-sm text-gray-600">Show this code at the school store. {{ $order->student?->first_name }} can collect with it too.</p>
        @elseif ($order->status === 'reserved')
            <p class="rounded bg-amber-50 p-2 text-sm text-amber-900">
                {{ $order->payment_method === 'invoice' ? 'Waiting for the bursar to add this to your fees.' : 'Held for you until '.$order->reserved_until?->timezone(config('figureedu.timezone'))->format('j M').'. Pay at the store when you collect.' }}
                Pickup code: <span class="font-mono font-semibold">{{ $order->pickup_code }}</span>
            </p>
        @endif
    </section>

    <section class="bg-white rounded-lg shadow-sm p-4">
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($order->items as $i)
                <li class="flex justify-between py-2"><span>{{ $i->description }} × {{ $i->quantity }}@if ($i->collected_quantity)<span class="block text-xs text-green-700">{{ $i->collected_quantity }} collected</span>@endif</span><span>{{ $m($i->unit_price_kobo * $i->quantity) }}</span></li>
            @endforeach
            <li class="flex justify-between py-2 font-semibold"><span>Total</span><span>{{ $m($order->total_kobo) }}</span></li>
        </ul>
    </section>

    @if ($order->status === 'pending')
        <form method="POST" action="{{ route('portal.store.pay', $order) }}">@csrf<button class="w-full rounded-md px-4 py-2 font-medium text-white" style="background: var(--brand, #4f46e5)">Pay {{ $m($order->total_kobo) }} now</button></form>
    @endif
    @if (in_array($order->status, ['pending', 'reserved'], true))
        <form method="POST" action="{{ route('portal.store.cancel', $order) }}" onsubmit="return confirm('Cancel this order?')">@csrf<button class="text-sm text-red-700 underline">Cancel order</button></form>
    @endif
    <a href="{{ route('portal.store') }}" class="block text-sm text-indigo-700 underline">Back to the store</a>
</x-portal>
