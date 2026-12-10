@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Expenses" width="max-w-7xl">
    @include('accounts._tabs')
    @if ($pending)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">{{ $pending }} {{ \Illuminate\Support\Str::plural('expense', $pending) }} ({{ $m($pendingKobo) }}) waiting for approval.</p>
    @endif

    @can('expenses.record')
        <x-card title="Record an expense" subtitle="It counts in the accounts once someone else approves it.">
            <form method="POST" action="{{ route('accounts.expenses.store') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-3">@csrf
                <x-select name="expense_category_id" label="Category" :options="$categories->where('is_active', true)->pluck('name', 'id')" placeholder="Choose" required />
                <x-field name="amount" label="Amount (₦)" type="number" step="0.01" min="1" required />
                <x-field name="spent_on" label="Date" type="date" :value="today()->toDateString()" required />
                <x-field name="payee" label="Paid to" required />
                <x-select name="method" label="Paid by" :options="\App\Models\Expense::METHODS" required />
                <x-field name="reference" label="Reference (optional)" />
                <x-field name="description" label="What for (optional)" class="sm:col-span-2" />
                <div>
                    <x-input-label for="receipt" value="Receipt photo or PDF (optional)" />
                    <input id="receipt" name="receipt" type="file" accept="image/*,application/pdf" class="mt-1 block w-full text-sm">
                    <x-input-error :messages="$errors->get('receipt')" class="mt-1" />
                </div>
                <div class="sm:col-span-3"><x-primary-button>Record expense</x-primary-button></div>
            </form>
        </x-card>
    @endcan

    <x-card>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-select name="status" label="Status" :options="\App\Models\Expense::STATUSES" placeholder="All" :value="request('status')" />
            <x-select name="category" label="Category" :options="$categories->pluck('name', 'id')" placeholder="All" :value="request('category')" />
            <x-field name="from" label="From" type="date" :value="request('from')" />
            <x-field name="to" label="To" type="date" :value="request('to')" />
            <x-secondary-button type="submit">Filter</x-secondary-button>
        </form>
    </x-card>

    <x-table :headers="['Date', 'Category', 'Paid to', 'Amount', 'Recorded by', 'Status', '']">
        @forelse ($expenses as $e)
            <tr>
                <td class="p-3 whitespace-nowrap">{{ $e->spent_on->format('j M Y') }}</td>
                <td class="p-3">{{ $e->category->name }}</td>
                <td class="p-3">{{ $e->payee }}@if ($e->description)<br><span class="text-xs text-gray-500">{{ $e->description }}</span>@endif</td>
                <td class="p-3 text-right">{{ $m($e->amount_kobo) }}<br><span class="text-xs text-gray-500">{{ \App\Models\Expense::METHODS[$e->method] ?? $e->method }}</span></td>
                <td class="p-3">{{ $e->recorder?->name }}</td>
                <td class="p-3">{{ \App\Models\Expense::STATUSES[$e->status] }}@if ($e->approver)<br><span class="text-xs text-gray-500">by {{ $e->approver->name }}</span>@endif @if ($e->review_note)<br><span class="text-xs text-red-700">{{ $e->review_note }}</span>@endif</td>
                <td class="p-3 whitespace-nowrap">
                    @if ($e->receipt_path)<a class="text-indigo-700 underline text-xs" href="{{ route('accounts.expenses.receipt', $e) }}" target="_blank">Receipt</a>@endif
                    @if ($e->status === 'pending' && auth()->user()->can('expenses.approve') && $e->recorded_by !== auth()->id())
                        <form method="POST" action="{{ route('accounts.expenses.approve', $e) }}" class="inline">@csrf<button class="text-green-700 underline text-xs">Approve</button></form>
                        <form method="POST" action="{{ route('accounts.expenses.reject', $e) }}" class="inline" data-prompt="Reason for rejecting?" data-prompt-into="reason">@csrf<input type="hidden" name="reason"><button class="text-red-700 underline text-xs">Reject</button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">No expenses yet.</td></tr>
        @endforelse
    </x-table>
    {{ $expenses->links() }}

    @can('expenses.approve')
        <x-card title="Categories">
            <p class="text-sm text-gray-600">{{ $categories->pluck('name')->join(', ') }}</p>
            <form method="POST" action="{{ route('accounts.categories.store') }}" class="mt-3 flex items-end gap-2">@csrf
                <x-field name="name" label="New category" />
                <x-secondary-button type="submit">Add</x-secondary-button>
            </form>
        </x-card>
    @endcan
</x-page>
