@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Cash book" width="max-w-7xl">
    <x-slot name="actions"><x-button-link :href="route('accounts.export', ['from' => $from->toDateString(), 'to' => $to->toDateString()])">Download (CSV)</x-button-link></x-slot>
    @include('accounts._tabs')
    @include('accounts._period')
    <x-table :headers="['Date', 'Account', 'Details', 'Method', 'In', 'Out', 'Balance']">
        @forelse ($rows as $r)
            <tr>
                <td class="p-3 whitespace-nowrap">{{ $r['date']->format('j M Y') }}</td>
                <td class="p-3">{{ $r['line'] }}</td>
                <td class="p-3 text-gray-600">{{ $r['detail'] }}</td>
                <td class="p-3">{{ $methods[$r['method']] ?? $r['method'] }}</td>
                <td class="p-3 text-right text-emerald-700">{{ $r['in'] ? $m($r['in']) : '' }}</td>
                <td class="p-3 text-right text-red-700">{{ $r['out'] ? $m($r['out']) : '' }}</td>
                <td class="p-3 text-right font-medium">{{ $m($r['balance']) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">Nothing in this period.</td></tr>
        @endforelse
    </x-table>
</x-page>
