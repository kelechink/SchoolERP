<nav class="flex flex-wrap gap-2 text-sm" aria-label="Accounts">
    @foreach ([
        ['Income and expenditure', route('accounts.statement'), 'accounts.statement'],
        ['Cash book', route('accounts.cashbook'), 'accounts.cashbook'],
        ['Expenses', route('accounts.expenses'), 'accounts.expenses*'],
    ] as [$label, $url, $pattern])
        <a href="{{ $url }}" @class(['px-3 py-1.5 rounded-md', 'bg-indigo-700 text-white' => request()->routeIs($pattern), 'bg-white text-gray-700 hover:bg-gray-50' => ! request()->routeIs($pattern)])>{{ $label }}</a>
    @endforeach
</nav>
