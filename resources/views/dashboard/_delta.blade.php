{{-- A change against the previous period: arrow + figure + words, never colour alone. --}}
@if ($change !== null)
    @php($up = $change > 0)
    <p class="mt-1 flex items-center gap-1 text-xs">
        <span @class(['inline-flex items-center gap-0.5 font-semibold', 'text-[color:var(--viz-good-text)]' => $up, 'text-red-700' => $change < 0, 'text-gray-600' => $change == 0])>
            <span aria-hidden="true">{{ $up ? '▲' : ($change < 0 ? '▼' : '■') }}</span>{{ $up ? '+' : '' }}{{ $change }}{{ $unit }}
        </span>
        <span class="text-gray-500">{{ $vs }}</span>
    </p>
@endif
