@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Accounts" width="max-w-5xl">
    @include('accounts._tabs')
    @include('accounts._period')
    @if ($pending)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">{{ $pending }} {{ \Illuminate\Support\Str::plural('expense', $pending) }} waiting for approval are not counted yet. <a class="underline" href="{{ route('accounts.expenses', ['status' => 'pending']) }}">Review them</a></p>
    @endif

    <div class="grid gap-4 sm:grid-cols-3">
        <x-card><p class="text-sm text-gray-500">Money in</p><p class="mt-1 text-2xl font-semibold text-emerald-700">{{ $m($statement['total_in']) }}</p></x-card>
        <x-card><p class="text-sm text-gray-500">Money out</p><p class="mt-1 text-2xl font-semibold text-red-700">{{ $m($statement['total_out']) }}</p></x-card>
        <x-card><p class="text-sm text-gray-500">{{ $statement['surplus'] >= 0 ? 'Surplus' : 'Deficit' }}</p><p @class(['mt-1 text-2xl font-semibold', 'text-emerald-700' => $statement['surplus'] >= 0, 'text-red-700' => $statement['surplus'] < 0])>{{ $m(abs($statement['surplus'])) }}</p></x-card>
    </div>

    <x-card title="Income and expenditure" subtitle="{{ $from->format('j M Y') }} to {{ $to->format('j M Y') }}">
        <table class="w-full text-sm">
            <tr><th colspan="2" class="pb-1 text-left font-medium text-gray-700">Income</th></tr>
            @forelse ($statement['income'] as $line => $kobo)
                <tr class="border-t border-gray-100"><td class="py-1.5">{{ $line }}</td><td class="py-1.5 text-right">{{ $m($kobo) }}</td></tr>
            @empty
                <tr><td colspan="2" class="py-1.5 text-gray-500">No income in this period.</td></tr>
            @endforelse
            <tr class="border-t border-gray-300 font-medium"><td class="py-1.5">Total income</td><td class="py-1.5 text-right">{{ $m($statement['total_in']) }}</td></tr>
            <tr><th colspan="2" class="pb-1 pt-5 text-left font-medium text-gray-700">Expenditure</th></tr>
            @forelse ($statement['expenditure'] as $line => $kobo)
                <tr class="border-t border-gray-100"><td class="py-1.5">{{ $line }}</td><td class="py-1.5 text-right">{{ $m($kobo) }}</td></tr>
            @empty
                <tr><td colspan="2" class="py-1.5 text-gray-500">No approved spending in this period.</td></tr>
            @endforelse
            <tr class="border-t border-gray-300 font-medium"><td class="py-1.5">Total expenditure</td><td class="py-1.5 text-right">{{ $m($statement['total_out']) }}</td></tr>
            <tr class="border-t-2 border-gray-800 font-semibold"><td class="py-2">{{ $statement['surplus'] >= 0 ? 'Surplus' : 'Deficit' }}</td><td class="py-2 text-right">{{ $m(abs($statement['surplus'])) }}</td></tr>
        </table>
        <p class="mt-3 text-xs text-gray-500">Income is fee payments received and store sales (orders added to the fees invoice are counted once, as fees). Expenditure is approved expenses and paid payroll runs (gross pay).</p>
    </x-card>

    @if ($statement['months']->count() > 1)
        <x-card title="By month">
            <x-table :headers="['Month', 'In', 'Out', 'Net']">
                @foreach ($statement['months'] as $row)
                    <tr><td class="p-3">{{ $row['month'] }}</td><td class="p-3 text-right">{{ $m($row['in']) }}</td><td class="p-3 text-right">{{ $m($row['out']) }}</td>
                        <td @class(['p-3 text-right', 'text-red-700' => $row['in'] < $row['out']])>{{ $m($row['in'] - $row['out']) }}</td></tr>
                @endforeach
            </x-table>
        </x-card>
    @endif
</x-page>
