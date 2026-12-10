@php($m = fn ($k) => \App\Support\Money::format((int) $k))
@php($supplied = $deliveries->sum('total_cost_kobo'))
@php($paid = $deliveries->sum('paid_kobo'))
<x-page :title="$supplier->name">
    @include('inventory._nav')
    <p class="text-sm"><a href="{{ route('inventory.suppliers') }}" class="text-indigo-700 underline">All suppliers</a></p>
    <div class="grid gap-4 sm:grid-cols-3">
        <x-card><p class="text-sm text-gray-500">Supplied</p><p class="text-2xl font-semibold">{{ $m($supplied) }}</p><p class="text-sm text-gray-500">{{ $deliveries->count() }} deliveries</p></x-card>
        <x-card><p class="text-sm text-gray-500">Paid</p><p class="text-2xl font-semibold">{{ $m($paid) }}</p></x-card>
        <x-card><p class="text-sm text-gray-500">Still owed</p><p class="text-2xl font-semibold {{ $supplied > $paid ? 'text-red-700' : '' }}">{{ $m($supplied - $paid) }}</p></x-card>
    </div>

    <x-card title="What they supplied">
        <x-table :headers="['Item', 'Quantity', 'Cost']">
            @forelse ($items as $i)
                <tr><td class="p-3">{{ $i['name'] }}</td><td class="p-3">{{ number_format($i['quantity']) }}</td><td class="p-3">{{ $m($i['cost_kobo']) }}</td></tr>
            @empty
                <tr><td colspan="3" class="p-3 text-gray-500">Nothing received from this supplier yet.</td></tr>
            @endforelse
        </x-table>
    </x-card>

    <x-card title="Deliveries">
        <x-table :headers="['Received', 'Invoice', 'Cost', 'Paid', 'Owed', 'By', '']">
            @forelse ($deliveries as $d)
                <tr>
                    <td class="p-3">{{ $d->received_on->format('j M Y') }}</td>
                    <td class="p-3">{{ $d->invoice_no }}@if ($d->invoice_path) <a href="{{ route('inventory.deliveries.invoice', $d) }}" class="text-indigo-700 underline">file</a>@endif</td>
                    <td class="p-3"><a href="{{ route('inventory.movements', ['delivery' => $d->ulid]) }}" class="text-indigo-700 underline">{{ $m($d->total_cost_kobo) }}</a></td>
                    <td class="p-3">{{ $m($d->paid_kobo) }}</td>
                    <td class="p-3 {{ $d->owedKobo() ? 'text-red-700' : '' }}">{{ $m($d->owedKobo()) }}</td>
                    <td class="p-3">{{ $d->receiver?->name }}</td>
                    <td class="p-3">@if ($d->owedKobo() && auth()->user()->can('inventory.approve'))
                        <form method="POST" action="{{ route('inventory.deliveries.pay', $d) }}" class="flex gap-2">@csrf<input name="amount" type="number" step="0.01" min="1" placeholder="₦" aria-label="Amount" class="w-28 rounded-md border-gray-300 text-sm"><x-secondary-button type="submit">Pay</x-secondary-button></form>
                    @endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-3 text-gray-500">No deliveries.</td></tr>
            @endforelse
        </x-table>
    </x-card>

    <x-card title="Payments made after delivery" subtitle="Amounts paid on the day of delivery are included in each delivery's Paid column.">
        <x-table :headers="['Date', 'Amount', 'Recorded by']">
            @forelse ($payments as $p)
                <tr><td class="p-3">{{ $p->created_at->setTimezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}</td><td class="p-3">{{ $m($p->properties['amount_kobo'] ?? 0) }}</td><td class="p-3">{{ $p->causer?->name }}</td></tr>
            @empty
                <tr><td colspan="3" class="p-3 text-gray-500">None yet.</td></tr>
            @endforelse
        </x-table>
    </x-card>

    @can('inventory.manage')
        <x-card title="Contact details">
            <form method="POST" action="{{ route('inventory.suppliers.update', $supplier) }}" class="grid gap-3 sm:grid-cols-4">@csrf @method('PUT')
                <x-field name="name" label="Name" :value="$supplier->name" required />
                <x-field name="phone" label="Phone" :value="$supplier->phone" />
                <x-field name="email" label="Email" type="email" :value="$supplier->email" />
                <x-field name="notes" label="Notes" :value="$supplier->notes" />
                <div><x-primary-button>Save</x-primary-button></div>
            </form>
        </x-card>
    @endcan
</x-page>
