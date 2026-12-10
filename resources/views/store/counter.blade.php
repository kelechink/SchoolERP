@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Counter sale">
    @include('inventory._nav')
    <x-card title="Sell at the store" subtitle="For a child or parent buying in person. Payment is taken now and the items leave the store at once.">
        <form method="POST" action="{{ route('store.counter.store') }}" x-data="{ q: '' }" class="space-y-4">@csrf
            <div class="grid gap-3 sm:grid-cols-3">
                <x-field name="student" label="Admission no. (optional)" />
                <x-select name="method" label="Paid by" :options="['cash' => 'Cash', 'pos' => 'POS', 'transfer' => 'Bank transfer']" />
                <div><x-input-label for="filter" value="Find an item" /><input id="filter" x-model="q" class="mt-1 block w-full rounded-md border-gray-300" placeholder="Type to filter"></div>
            </div>
            <x-table :headers="['Item', 'Price', 'Available', 'Quantity']">
                @foreach ($variants as $v)
                    <tr x-show="!q || {{ Js::from(strtolower($v->name())) }}.includes(q.toLowerCase())">
                        <td class="p-2">{{ $v->name() }}</td><td class="p-2">{{ $m($v->price_kobo) }}</td><td class="p-2">{{ $v->available() }}</td>
                        <td class="p-2"><input type="number" name="lines[{{ $v->ulid }}]" min="0" max="{{ min(50, $v->available()) }}" value="{{ old('lines.'.$v->ulid, 0) }}" class="w-20 rounded-md border-gray-300 text-sm" @disabled($v->available() === 0)></td>
                    </tr>
                @endforeach
            </x-table>
            <x-primary-button>Record sale</x-primary-button>
        </form>
    </x-card>
</x-page>
