<x-page title="Fee structure" width="max-w-full">
    @include('fees._tabs')
    <x-card>
        <div class="flex flex-wrap items-end gap-4">
            <form method="GET" class="flex items-end gap-2">
                <x-select name="term" label="Term" :options="$terms->mapWithKeys(fn ($t) => [$t->ulid => $t->label()])->all()" :value="$term->ulid" onchange="this.form.submit()" />
            </form>
            <form method="POST" action="{{ route('fees.structure.copy') }}" class="flex items-end gap-2">
                @csrf <input type="hidden" name="term" value="{{ $term->ulid }}">
                <x-select name="from" label="Copy amounts from" :options="$terms->where('id', '!=', $term->id)->mapWithKeys(fn ($t) => [$t->ulid => $t->label()])->all()" />
                <x-secondary-button type="submit">Copy</x-secondary-button>
            </form>
        </div>
    </x-card>

    @if ($items->isEmpty())
        <x-card><p class="text-sm">Add fee items first under <a class="text-indigo-700 underline" href="{{ route('fees.items') }}">Items and discounts</a>.</p></x-card>
    @else
        <form method="POST" action="{{ route('fees.structure.update') }}">
            @csrf @method('PUT') <input type="hidden" name="term" value="{{ $term->ulid }}">
            <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500">
                        <tr><th class="p-2 text-left sticky left-0 bg-gray-50">Class</th>
                            @foreach ($items as $item)<th class="p-2 whitespace-nowrap">{{ $item->name }}@if ($item->is_optional)<span class="text-xs"> (optional)</span>@endif</th>@endforeach
                            <th class="p-2">Compulsory total</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($classes as $class)
                            <tr>
                                <td class="p-2 sticky left-0 bg-white whitespace-nowrap">{{ $class->name }}</td>
                                @foreach ($items as $item)
                                    @php($v = $amounts[$class->id.'|'.$item->id] ?? null)
                                    <td class="p-1"><input name="amounts[{{ $class->id }}][{{ $item->id }}]" inputmode="decimal" aria-label="{{ $class->name }} {{ $item->name }} (₦)"
                                        value="{{ $v ? \App\Support\Money::naira($v) : '' }}" class="w-28 text-right border-gray-300 rounded-md text-sm"></td>
                                @endforeach
                                <td class="p-2 text-right whitespace-nowrap">{{ \App\Support\Money::format($items->where('is_optional', false)->sum(fn ($i) => $amounts[$class->id.'|'.$i->id] ?? 0)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-gray-500 mt-2">Amounts in naira. Leave blank for items a class does not pay.</p>
            <div class="mt-3"><x-primary-button>Save fee structure</x-primary-button></div>
        </form>
    @endif
</x-page>
