<x-page title="Class book lists">
    @include('inventory._nav')
    <p class="text-sm text-gray-600">What each class needs this term ({{ $term?->label() ?? 'no current term' }}). Parents see their child's list first in the store.</p>
    <nav class="flex flex-wrap gap-2 text-sm">
        @foreach ($classes as $c)
            <a href="{{ route('inventory.book-lists', ['class' => $c->id]) }}" class="rounded-md px-3 py-1.5 {{ $class?->id === $c->id ? 'bg-indigo-700 text-white' : 'bg-white shadow-sm' }}">{{ $c->name }}</a>
        @endforeach
    </nav>
    @if ($class)
        <x-table :headers="['Title', 'Copies each', 'Required', 'Students', 'Available', 'Still needed', 'Shortfall', '']">
            @forelse ($entries as $e)
                @php($a = $availability->get($e->inventory_item_id))
                <tr>
                    <td class="p-3">{{ $e->item->name }}</td><td class="p-3">{{ $e->quantity }}</td><td class="p-3">{{ $e->is_required ? 'Yes' : 'Optional' }}</td>
                    <td class="p-3">{{ $a['students'] ?? 0 }}</td><td class="p-3">{{ $a['available'] ?? 0 }}</td><td class="p-3">{{ $a['need'] ?? 0 }}</td>
                    <td class="p-3 {{ ($a['shortfall'] ?? 0) > 0 ? 'text-red-700 font-medium' : '' }}">{{ $a['shortfall'] ?? 0 }}</td>
                    <td class="p-3 text-right">@can('inventory.manage')<form method="POST" action="{{ route('inventory.book-lists.destroy', $e->id) }}">@csrf @method('DELETE')<button class="text-red-700 underline">Remove</button></form>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="8" class="p-3 text-gray-500">No book list for {{ $class->name }} yet.</td></tr>
            @endforelse
        </x-table>
        @can('inventory.manage')
            <x-card title="Add to {{ $class->name }}'s list">
                <form method="POST" action="{{ route('inventory.book-lists.store') }}" class="flex flex-wrap items-end gap-3">@csrf
                    <input type="hidden" name="school_class_id" value="{{ $class->id }}">
                    <x-select name="inventory_item_id" label="Item" :options="$items" />
                    <x-field name="quantity" label="Copies each" type="number" min="1" value="1" />
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1" checked class="rounded border-gray-300"> Required</label>
                    <x-primary-button>Add</x-primary-button>
                </form>
            </x-card>
        @endcan
    @endif
</x-page>
