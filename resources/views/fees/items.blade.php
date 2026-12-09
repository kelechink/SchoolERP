<x-page title="Fee items and discounts" width="max-w-5xl">
    @include('fees._tabs')
    <x-card title="Fee items" subtitle="Order sets what a part payment clears first (lower first). Optional items are only billed to students who take them.">
        <div class="space-y-2">
            @foreach ($items as $item)
                <form method="POST" action="{{ route('fees.items.update', $item) }}" class="flex flex-wrap items-center gap-2">
                    @csrf @method('PUT')
                    <input name="name" value="{{ $item->name }}" aria-label="Name" class="border-gray-300 rounded-md text-sm w-48">
                    <select name="category" aria-label="Category" class="border-gray-300 rounded-md text-sm">
                        @foreach (\App\Models\FeeItem::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected($item->category === $k)>{{ $v }}</option>@endforeach
                    </select>
                    <input name="priority" type="number" value="{{ $item->priority }}" aria-label="Order" class="border-gray-300 rounded-md text-sm w-20">
                    <label class="text-sm"><input type="checkbox" name="is_optional" value="1" @checked($item->is_optional)> Optional</label>
                    <label class="text-sm"><input type="checkbox" name="is_active" value="1" @checked($item->is_active)> Active</label>
                    <x-secondary-button type="submit">Save</x-secondary-button>
                </form>
            @endforeach
        </div>
        <form method="POST" action="{{ route('fees.items.store') }}" class="mt-4 pt-4 border-t flex flex-wrap items-end gap-2">
            @csrf
            <x-field name="name" label="New item" required />
            <x-select name="category" label="Category" :options="\App\Models\FeeItem::CATEGORIES" />
            <x-field name="priority" label="Order" type="number" value="100" />
            <label class="text-sm pb-2"><input type="checkbox" name="is_optional" value="1"> Optional</label>
            <x-primary-button>Add</x-primary-button>
        </form>
    </x-card>

    <x-card title="Discounts" subtitle="Scholarships, staff children, siblings. Give them to students from each student's fees page.">
        <x-table :headers="['Name', 'Amount', 'Applies to', 'Students']">
            @forelse ($discounts as $d)
                <tr><td class="p-3">{{ $d->name }}</td><td class="p-3">{{ $d->describe() }}</td><td class="p-3">{{ $d->feeItem?->name ?? 'All compulsory items' }}</td><td class="p-3">{{ $d->students_count }}</td></tr>
            @empty
                <tr><td colspan="4" class="p-3 text-gray-500">No discounts yet.</td></tr>
            @endforelse
        </x-table>
        <form method="POST" action="{{ route('fees.discounts.store') }}" class="mt-4 flex flex-wrap items-end gap-2">
            @csrf
            <x-field name="name" label="Name" required />
            <x-select name="type" label="Type" :options="['percent' => 'Percentage', 'fixed' => 'Fixed amount (₦)']" />
            <x-field name="value" label="Value" required />
            <x-select name="fee_item_id" label="Applies to" :options="['' => 'All compulsory items'] + $items->pluck('name', 'id')->all()" />
            <x-primary-button>Add discount</x-primary-button>
        </form>
    </x-card>
</x-page>
