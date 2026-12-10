<nav class="flex flex-wrap gap-2 text-sm" aria-label="Fees">
    @foreach (array_filter([
        ['Invoices', route('fees.invoices'), 'fees.invoices*', true],
        ['Payments', route('fees.payments'), 'fees.payments*', true],
        ['Debtors', route('fees.debtors'), 'fees.debtors*', true],
        ['Fee structure', route('fees.structure'), 'fees.structure*', auth()->user()->can('fees.manage')],
        ['Items and discounts', route('fees.items'), 'fees.items*', auth()->user()->can('fees.manage')],
    ], fn ($t) => $t[3]) as [$label, $url, $pattern])
        <a href="{{ $url }}" @class(['px-3 py-1.5 rounded-md', 'bg-indigo-700 text-white' => request()->routeIs($pattern), 'bg-white text-gray-700 hover:bg-gray-50' => ! request()->routeIs($pattern)])>{{ $label }}</a>
    @endforeach
</nav>
