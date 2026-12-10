@php($u = auth()->user())
@php($tabs = array_filter([
    'inventory.index' => $u->can('inventory.view') ? 'Overview' : null,
    'inventory.items' => $u->can('inventory.view') ? 'Items' : null,
    'inventory.deliveries' => $u->can('inventory.view') ? 'Stock in and out' : null,
    'inventory.suppliers' => $u->can('inventory.view') ? 'Suppliers' : null,
    'inventory.book-lists' => $u->can('inventory.view') ? 'Book lists' : null,
    'inventory.counts' => $u->can('inventory.view') ? 'Stocktakes' : null,
    'store.orders' => 'Store orders',
    'store.pickup' => $u->can('store.pickup') ? 'Pickup desk' : null,
    'store.counter' => $u->can('inventory.manage') ? 'Counter sale' : null,
    'inventory.approvals' => $u->can('inventory.view') ? 'Approvals and cash' : null,
]))
<nav class="flex flex-wrap gap-2 text-sm" aria-label="Inventory">
    @foreach ($tabs as $route => $label)
        <a href="{{ route($route) }}" class="rounded-md px-3 py-1.5 {{ request()->routeIs($route) || request()->routeIs($route.'.*') ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm' }}">{{ $label }}</a>
    @endforeach
</nav>
