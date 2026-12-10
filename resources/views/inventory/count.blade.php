<x-page title="Stocktake">
    @include('inventory._nav')
    <p class="text-sm text-gray-600">Started {{ $count->created_at->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }} · {{ ucfirst($count->status) }}{{ $count->notes ? ' · '.$count->notes : '' }}</p>
    @php($open = $count->status === 'open' && auth()->user()->can('inventory.manage'))
    <form method="POST" action="{{ route('inventory.counts.update', $count) }}">@csrf @method('PUT')
        <x-table :headers="['Item', 'Location', 'Expected', 'Counted', 'Difference']">
            @foreach ($lines as $line)
                <tr>
                    <td class="p-3">{{ $line->variant->name() }}</td><td class="p-3">{{ $line->variant->location }}</td><td class="p-3">{{ $line->expected }}</td>
                    <td class="p-3">@if ($open)<input type="number" min="0" name="counted[{{ $line->id }}]" value="{{ $line->counted }}" class="w-24 rounded-md border-gray-300 text-sm">@else{{ $line->counted ?? '–' }}@endif</td>
                    <td class="p-3 {{ ($line->variance() ?? 0) < 0 ? 'text-red-700' : '' }}">{{ $line->variance() === null ? '' : ($line->variance() > 0 ? '+' : '').$line->variance() }}</td>
                </tr>
            @endforeach
        </x-table>
        @if ($open)<div class="mt-3"><x-primary-button>Save counts</x-primary-button></div>@endif
    </form>
    @if ($open)
        <form method="POST" action="{{ route('inventory.counts.close', $count) }}" onsubmit="return confirm('Close the stocktake and record the differences?')">@csrf<x-danger-button>Close and record differences</x-danger-button></form>
    @endif
</x-page>
