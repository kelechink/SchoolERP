@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Stock in and out">
    @include('inventory._nav')
    @can('inventory.manage')
        <div class="grid gap-6 lg:grid-cols-2">
            <x-card title="Receive a delivery" subtitle="Stock goes up and the supplier's invoice is kept.">
                <form method="POST" action="{{ route('inventory.deliveries.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-select name="supplier_id" label="Supplier" :options="$suppliers" placeholder="–" />
                        <x-field name="invoice_no" label="Supplier invoice no." />
                        <x-field name="received_on" label="Received on" type="date" :value="today()->toDateString()" />
                    </div>
                    @for ($i = 0; $i < 6; $i++)
                        <div class="grid grid-cols-6 gap-2">
                            <x-select class="col-span-4" :name="'lines['.$i.'][variant]'" :label="$i ? null : 'Item'" :options="$variants" placeholder="–" />
                            <x-field :name="'lines['.$i.'][quantity]'" :label="$i ? '' : 'Qty'" type="number" min="0" />
                            <x-field :name="'lines['.$i.'][unit_cost]'" :label="$i ? '' : 'Unit cost ₦'" type="number" step="0.01" min="0" />
                        </div>
                    @endfor
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-field name="paid" label="Paid to supplier now (₦)" type="number" step="0.01" min="0" value="0" />
                        <div><x-input-label for="invoice" value="Supplier invoice (PDF or photo)" /><input id="invoice" type="file" name="invoice" accept=".pdf,image/*" class="mt-1 text-sm"></div>
                    </div>
                    <x-primary-button>Receive</x-primary-button>
                </form>
            </x-card>
            <x-card title="Take stock out" subtitle="Damages and write-offs are recorded at once with your name. Issues to staff wait for the bursar.">
                <form method="POST" action="{{ route('inventory.stock-out') }}" class="space-y-3">@csrf
                    <x-select name="type" label="What happened" :options="['issue' => 'Issue to staff or a department', 'damage' => 'Damaged', 'write_off' => 'Write off (lost, expired)']" />
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-select name="department_id" label="Department (for issues)" :options="$departments" placeholder="–" />
                        <x-select name="staff_id" label="Staff member (for issues)" :options="$staff" placeholder="–" />
                    </div>
                    @for ($i = 0; $i < 4; $i++)
                        <div class="grid grid-cols-5 gap-2">
                            <x-select class="col-span-4" :name="'lines['.$i.'][variant]'" :label="$i ? null : 'Item'" :options="$variants" placeholder="–" />
                            <x-field :name="'lines['.$i.'][quantity]'" :label="$i ? '' : 'Qty'" type="number" min="0" />
                        </div>
                    @endfor
                    <x-field name="reason" label="Reason" required />
                    <x-primary-button>Record</x-primary-button>
                </form>
            </x-card>
        </div>
    @endcan

    <x-table :headers="['Received', 'Supplier', 'Invoice', 'Cost', 'Paid', 'Owed', 'By', '']">
        @forelse ($deliveries as $d)
            <tr>
                <td class="p-3">{{ $d->received_on->format('j M Y') }}</td><td class="p-3">{{ $d->supplier?->name ?? '–' }}</td>
                <td class="p-3">{{ $d->invoice_no }}@if ($d->invoice_path) <a href="{{ route('inventory.deliveries.invoice', $d) }}" class="text-indigo-700 underline">file</a>@endif</td>
                <td class="p-3"><a href="{{ route('inventory.movements', ['delivery' => $d->ulid]) }}" class="text-indigo-700 underline">{{ $m($d->total_cost_kobo) }}</a></td>
                <td class="p-3">{{ $m($d->paid_kobo) }}</td><td class="p-3 {{ $d->owedKobo() ? 'text-red-700' : '' }}">{{ $m($d->owedKobo()) }}</td>
                <td class="p-3">{{ $d->receiver?->name }}</td>
                <td class="p-3">@if ($d->owedKobo() && auth()->user()->can('inventory.approve'))
                    <form method="POST" action="{{ route('inventory.deliveries.pay', $d) }}" class="flex gap-2">@csrf<input name="amount" type="number" step="0.01" min="1" placeholder="₦" class="w-28 rounded-md border-gray-300 text-sm"><x-secondary-button type="submit">Pay</x-secondary-button></form>
                @endif</td>
            </tr>
        @empty
            <tr><td colspan="8" class="p-3 text-gray-500">No deliveries yet.</td></tr>
        @endforelse
    </x-table>
    {{ $deliveries->links() }}
</x-page>
