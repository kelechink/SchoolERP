<x-page title="Inventory and store">
    @include('inventory._nav')
    @if ($pending && auth()->user()->can('inventory.approve'))
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-900">{{ $pending }} request(s) waiting for your approval. <a href="{{ route('inventory.approvals') }}" class="underline">Review</a></p>
    @endif

    <nav class="flex flex-wrap gap-1 border-b border-gray-200 text-sm" aria-label="Views">
        @foreach (\App\Services\Inventory\InventoryReports::VIEWS as $key => $label)
            <a href="{{ route('inventory.index', array_filter(['view' => $key] + \Illuminate\Support\Arr::only($filters, ['category', 'class', 'from', 'to']))) }}"
               class="-mb-px border-b-2 px-3 py-2 {{ $view === $key ? 'border-indigo-600 text-indigo-700 font-medium' : 'border-transparent text-gray-600' }}">{{ $label }}@if ($key === 'alerts' && $alertCount) <span class="ml-1 rounded-full bg-red-100 px-1.5 text-xs text-red-800">{{ $alertCount }}</span>@endif</a>
        @endforeach
    </nav>

    <form method="GET" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm">
        <input type="hidden" name="view" value="{{ $view }}">
        <x-select name="category" label="Category" :options="$categories" :value="$filters['category'] ?? null" placeholder="All" />
        <x-select name="class" label="Class" :options="$classes" :value="$filters['class'] ?? null" placeholder="All" />
        <x-field name="from" label="From" type="date" :value="$filters['from']" />
        <x-field name="to" label="To" type="date" :value="$filters['to']" />
        <x-primary-button>Show</x-primary-button>
        <span class="ml-auto flex gap-2">
            <x-button-link variant="secondary" href="{{ route('inventory.export', request()->query() + ['view' => $view]) }}">Excel</x-button-link>
            <x-button-link variant="secondary" href="{{ route('inventory.export', request()->query() + ['view' => $view, 'format' => 'pdf']) }}">PDF</x-button-link>
        </span>
    </form>

    @include('inventory._sections')
</x-page>
