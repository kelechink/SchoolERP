@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page :title="$item->name">
    @include('inventory._nav')
    <x-table :headers="['Variant', 'Class', 'SKU', 'Cost', 'Price', 'On hand', 'Held', 'Reorder at', 'Location', '']">
        @foreach ($item->variants as $v)
            <tr>
                <td class="p-3 font-medium">{{ $v->label }}@unless ($v->is_active)<span class="text-xs text-gray-500"> (not in use)</span>@endunless</td>
                <td class="p-3">{{ $v->schoolClass?->name ?? 'Any' }}</td>
                <td class="p-3">{{ $v->sku }}</td>
                <td class="p-3">{{ $m($v->unit_cost_kobo) }}</td>
                <td class="p-3">{{ $m($v->price_kobo) }}@if ($p = $pendingPrices->get($v->id))<span class="block text-xs text-amber-700">{{ $m($p->payload['price_kobo']) }} waiting for approval</span>@endif</td>
                <td class="p-3"><a href="{{ route('inventory.movements', ['variant' => $v->ulid]) }}" class="text-indigo-700 underline">{{ $v->on_hand }}</a></td>
                <td class="p-3">{{ $v->reserved }}</td>
                <td class="p-3">{{ $v->reorder_level }}</td>
                <td class="p-3">{{ $v->location }}</td>
                <td class="p-3 text-right">@can('inventory.manage')<a href="#edit-{{ $v->ulid }}" class="text-indigo-700 underline">Edit</a>@endcan</td>
            </tr>
        @endforeach
    </x-table>

    @can('inventory.manage')
        @foreach ($item->variants as $v)
            <x-card :id="'edit-'.$v->ulid" :title="'Edit '.$v->label" subtitle="Price and cost changes need the bursar's approval.">
                <form method="POST" action="{{ route('inventory.variants.update', $v) }}" class="grid gap-3 sm:grid-cols-4">@csrf @method('PUT')
                    @include('inventory._variant-fields', ['variant' => $v])
                    <x-field name="reason" label="Reason for a price change" />
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v->is_active) class="rounded border-gray-300"> In use</label>
                    <div class="sm:col-span-4"><x-primary-button>Save</x-primary-button></div>
                </form>
            </x-card>
        @endforeach

        <x-card title="Add a variant" subtitle="Another size, colour or class edition.">
            <form method="POST" action="{{ route('inventory.variants.store', $item) }}" class="grid gap-3 sm:grid-cols-4">@csrf
                @include('inventory._variant-fields', ['variant' => null])
                <div class="sm:col-span-4"><x-primary-button>Add variant</x-primary-button></div>
            </form>
        </x-card>

        <x-card title="Item details">
            <form method="POST" action="{{ route('inventory.items.update', $item) }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-3">@csrf @method('PUT')
                <x-select name="inventory_category_id" label="Category" :options="$categories" :value="$item->inventory_category_id" />
                <x-field name="name" label="Name" :value="$item->name" required />
                <x-field name="description" label="Description" :value="$item->description" />
                <div><x-input-label for="photo" value="Photo" /><input id="photo" type="file" name="photo" accept="image/*" class="mt-1 text-sm"></div>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="sold_in_store" value="0"><input type="checkbox" name="sold_in_store" value="1" @checked($item->sold_in_store) class="rounded border-gray-300"> Sold to parents</label>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($item->is_active) class="rounded border-gray-300"> In use</label>
                <div class="sm:col-span-3"><x-primary-button>Save</x-primary-button></div>
            </form>
        </x-card>
    @endcan
</x-page>
