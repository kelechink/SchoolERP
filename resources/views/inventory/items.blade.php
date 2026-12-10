@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Items">
    @include('inventory._nav')
    <form method="GET" class="flex flex-wrap items-end gap-3">
        <x-field name="q" label="Search name or SKU" :value="request('q')" />
        <x-select name="category" label="Category" :options="$categories->pluck('name', 'id')" :value="request('category')" placeholder="All" />
        <x-primary-button>Search</x-primary-button>
    </form>

    <x-table :headers="['Item', 'Category', 'Variants', 'On hand', 'Price', 'Store']">
        @forelse ($items as $item)
            <tr>
                <td class="p-3"><a href="{{ route('inventory.items.show', $item) }}" class="font-medium text-indigo-700 underline">{{ $item->name }}</a>@unless ($item->is_active)<span class="ml-1 text-xs text-gray-500">(not in use)</span>@endunless</td>
                <td class="p-3">{{ $item->category->name }}</td>
                <td class="p-3 text-gray-600">{{ $item->variants->pluck('label')->join(', ') }}</td>
                <td class="p-3">{{ $item->variants->sum('on_hand') }}@if ($item->variants->contains(fn ($v) => $v->stockStatus() !== 'in'))<span class="ml-1 text-xs text-red-700">low/out</span>@endif</td>
                <td class="p-3">{{ $item->variants->isEmpty() ? '–' : $m($item->variants->min('price_kobo')).($item->variants->min('price_kobo') !== $item->variants->max('price_kobo') ? ' – '.$m($item->variants->max('price_kobo')) : '') }}</td>
                <td class="p-3">{{ $item->sold_in_store ? 'Sold to parents' : 'Not sold' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-3 text-gray-500">No items yet. Add your textbooks, uniforms and supplies below.</td></tr>
        @endforelse
    </x-table>
    {{ $items->links() }}

    @can('inventory.manage')
        <x-card title="Add an item" subtitle="Add the first variant now; more sizes or classes can be added on the item's page.">
            <form method="POST" action="{{ route('inventory.items.store') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-3">
                @csrf
                <x-select name="inventory_category_id" label="Category" :options="$categories->pluck('name', 'id')" />
                <x-field name="name" label="Name" required />
                <x-field name="description" label="Description (optional)" />
                @include('inventory._variant-fields', ['variant' => null])
                <div><x-input-label for="photo" value="Photo (optional)" /><input id="photo" type="file" name="photo" accept="image/*" class="mt-1 text-sm"></div>
                <label class="flex items-center gap-2 text-sm sm:col-span-3"><input type="hidden" name="sold_in_store" value="0"><input type="checkbox" name="sold_in_store" value="1" checked class="rounded border-gray-300"> Parents can buy it in the store</label>
                <div class="sm:col-span-3"><x-primary-button>Add item</x-primary-button></div>
            </form>
        </x-card>
        <div class="grid gap-6 lg:grid-cols-2">
            <x-card title="Categories">
                <ul class="mb-3 text-sm text-gray-700">@foreach ($categories as $c)<li>{{ $c->name }}{{ $c->is_consumable ? ' (issued to staff)' : '' }}</li>@endforeach</ul>
                <form method="POST" action="{{ route('inventory.categories.store') }}" class="flex flex-wrap items-end gap-3">@csrf
                    <x-field name="name" label="New category" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_consumable" value="1" class="rounded border-gray-300"> Consumable</label>
                    <x-primary-button>Add</x-primary-button>
                </form>
            </x-card>
            <x-card title="Suppliers">
                <ul class="mb-3 text-sm text-gray-700">@forelse ($suppliers as $s)<li>{{ $s->name }} <span class="text-gray-500">{{ $s->phone }}</span></li>@empty<li class="text-gray-500">None yet.</li>@endforelse</ul>
                <form method="POST" action="{{ route('inventory.suppliers.store') }}" class="grid gap-3 sm:grid-cols-3">@csrf
                    <x-field name="name" label="Supplier name" /><x-field name="phone" label="Phone" /><x-field name="email" label="Email" type="email" />
                    <div class="sm:col-span-3"><x-primary-button>Add supplier</x-primary-button></div>
                </form>
            </x-card>
        </div>
    @endcan
</x-page>
