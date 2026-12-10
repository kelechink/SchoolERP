@props(['values', 'color' => 'var(--viz-1)'])
@php
    $v = array_values($values);
    $n = count($v);
    $hi = max($v ?: [0]); $lo = min($v ?: [0]); $span = max(0.0001, $hi - $lo);
    $pts = collect($v)->map(fn ($y, $i) => round($n > 1 ? $i / ($n - 1) * 100 : 50, 2).','.round(28 - ($y - $lo) / $span * 24, 2))->join(' ');
@endphp
@if ($n > 1)
    <svg viewBox="0 0 100 30" preserveAspectRatio="none" {{ $attributes->merge(['class' => 'h-8 w-full']) }} aria-hidden="true">
        <polyline points="{{ $pts }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
    </svg>
@endif
