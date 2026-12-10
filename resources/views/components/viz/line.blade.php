{{--
    A line over time with a crosshair tooltip. Values plotted on a 0..max scale
    (or the given min/max, e.g. 0..100 for a percentage).
--}}
@props(['data', 'min' => 0, 'max' => null, 'height' => 200, 'suffix' => '', 'name' => 'Value', 'color' => 'var(--viz-1)', 'target' => null])
@php
    $data = array_values($data);
    $n = count($data);
    $hi = $max ?? \App\Support\Viz::scale((float) collect($data)->max('value'))[0];
    $lo = $min;
    $span = max(0.0001, $hi - $lo);
    $x = fn ($i) => $n > 1 ? $i / ($n - 1) * 100 : 50;
    $y = fn ($v) => 100 - (max($lo, min($hi, $v)) - $lo) / $span * 100;
    $path = collect($data)->map(fn ($d, $i) => ($i ? 'L' : 'M').round($x($i), 3).' '.round($y($d['value']), 3))->join(' ');
    $area = $n ? $path.' L'.round($x($n - 1), 3).' 100 L'.round($x(0), 3).' 100 Z' : '';
    $ticks = collect(range(0, 4))->map(fn ($k) => $lo + $span * $k / 4);
    $every = \App\Support\Viz::labelEvery($n);
@endphp
<figure {{ $attributes->merge(['class' => 'viz relative pt-2']) }} x-data="{ i: null }" @mouseleave="i = null">
    @if (! $n)
        <p class="flex items-center justify-center text-sm text-[color:var(--viz-ink-2)]" style="height: {{ $height }}px">No registers taken in this period.</p>
    @else
        <div class="flex gap-2">
            <div class="relative w-10 shrink-0 text-right text-[11px] tabular-nums text-[color:var(--viz-ink-2)]" style="height: {{ $height }}px" aria-hidden="true">
                @foreach ($ticks as $t)
                    <span class="absolute right-0 -translate-y-1/2" style="top: {{ $y($t) }}%">{{ round($t) }}{{ $suffix }}</span>
                @endforeach
            </div>
            <div class="relative flex-1">
                <div class="relative" style="height: {{ $height }}px" role="img" aria-label="{{ $name }}: {{ collect($data)->map(fn ($d) => $d['short'].' '.$d['value'].$suffix)->join(', ') }}">
                    @foreach ($ticks as $k => $t)
                        <div class="absolute inset-x-0 border-t {{ $k === 0 ? 'border-[color:var(--viz-axis)]' : 'border-[color:var(--viz-grid)]' }}" style="top: {{ $y($t) }}%" aria-hidden="true"></div>
                    @endforeach
                    @if ($target !== null)
                        <div class="absolute inset-x-0 border-t border-dashed border-gray-400" style="top: {{ $y($target) }}%" aria-hidden="true"></div>
                        <span class="absolute right-0 -translate-y-full pb-0.5 text-[10px] text-[color:var(--viz-ink-2)]" style="top: {{ $y($target) }}%">target {{ $target }}{{ $suffix }}</span>
                    @endif
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible" aria-hidden="true">
                        <path d="{{ $area }}" fill="{{ $color }}" fill-opacity="0.08" />
                        <path d="{{ $path }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                    </svg>
                    @if ($n <= 40)
                        @foreach ($data as $i => $d)
                            <span class="absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-[color:var(--viz-surface)]" style="left: {{ $x($i) }}%; top: {{ $y($d['value']) }}%; background: {{ $color }}" aria-hidden="true"></span>
                        @endforeach
                    @endif
                    {{-- Hover columns, wider than the marks. --}}
                    <div class="absolute inset-0 flex">
                        @foreach ($data as $i => $d)
                            <div class="h-full flex-1" @mouseenter="i = {{ $i }}"></div>
                        @endforeach
                    </div>
                    <template x-if="i !== null">
                        <div class="pointer-events-none absolute inset-y-0 border-l border-gray-400" :style="`left: ${@js(collect($data)->keys()->map(fn ($i) => $x($i))->all())[i]}%`">
                            <div class="absolute top-0 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs text-white shadow-lg">
                                <span class="block text-[11px] text-gray-300" x-text="@js(collect($data)->pluck('label')->all())[i]"></span>
                                <span class="font-semibold" x-text="@js(collect($data)->map(fn ($d) => $d['value'].$suffix.(isset($d['n']) ? ' · '.$d['n'].' marked' : ''))->all())[i]"></span>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="relative mt-1.5 h-4 text-[11px] text-[color:var(--viz-ink-2)]" aria-hidden="true">
                    @foreach ($data as $i => $d)
                        @if ($i % $every === 0)<span class="absolute -translate-x-1/2 whitespace-nowrap" style="left: {{ $x($i) }}%">{{ $d['short'] }}</span>@endif
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</figure>
