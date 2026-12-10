{{--
    Vertical columns with a hover tooltip. One series, one colour.
    data: list of ['label' => tooltip title, 'short' => axis label, 'value' => number]
    axis / tip: closures that format a value for the axis and the tooltip.
--}}
@props(['data', 'axis' => null, 'tip' => null, 'height' => 220, 'name' => 'Value', 'color' => 'var(--viz-1)'])
@php
    $axis ??= fn ($v) => \App\Support\Viz::short($v);
    $tip ??= fn ($v) => number_format($v);
    $data = array_values($data);
    [$top, $step] = \App\Support\Viz::scale((float) collect($data)->max('value'));
    $every = \App\Support\Viz::labelEvery(count($data));
    $ticks = range(0, $top, $step);
@endphp
<figure {{ $attributes->merge(['class' => 'viz relative pt-2']) }} x-data="{ tip: null }" @mouseleave="tip = null">
    <div class="flex gap-2">
        <div class="relative w-12 shrink-0 text-right text-[11px] tabular-nums text-[color:var(--viz-ink-2)]" style="height: {{ $height }}px" aria-hidden="true">
            @foreach ($ticks as $t)
                <span class="absolute right-0 translate-y-1/2" style="bottom: {{ $top ? $t / $top * 100 : 0 }}%">{{ $axis($t) }}</span>
            @endforeach
        </div>
        <div class="relative flex-1">
            <div class="relative flex items-end gap-[2px]" style="height: {{ $height }}px" role="img" aria-label="{{ $name }}: {{ collect($data)->map(fn ($d) => $d['short'].' '.$tip($d['value']))->join(', ') }}">
                <div class="absolute inset-0" aria-hidden="true">
                @foreach ($ticks as $t)
                    <div class="absolute inset-x-0 border-t {{ $t == 0 ? 'border-[color:var(--viz-axis)]' : 'border-[color:var(--viz-grid)]' }}" style="bottom: {{ $top ? $t / $top * 100 : 0 }}%"></div>
                @endforeach
            </div>
                @foreach ($data as $i => $d)
                    @php $pct = $top ? max($d['value'] > 0 ? 1.5 : 0, $d['value'] / $top * 100) : 0; @endphp
                    <div class="group relative flex h-full flex-1 cursor-default items-end justify-center"
                        @mouseenter="tip = { x: {{ ($i + 0.5) / max(1, count($data)) * 100 }}, y: {{ $pct }}, t: @js($d['label']), v: @js($tip($d['value'])) }">
                        <div class="w-full max-w-[44px] rounded-t transition-opacity group-hover:opacity-80" style="height: {{ $pct }}%; background: {{ $color }}"></div>
                    </div>
                @endforeach
            </div>
            <div class="relative mt-1.5 h-4 text-[11px] text-[color:var(--viz-ink-2)]" aria-hidden="true">
                @foreach ($data as $i => $d)
                    @if ($i % $every === 0)<span class="absolute -translate-x-1/2 whitespace-nowrap" style="left: {{ ($i + 0.5) / max(1, count($data)) * 100 }}%">{{ $d['short'] }}</span>@endif
                @endforeach
            </div>
            <div x-show="tip" x-cloak class="pointer-events-none absolute z-10 -translate-x-1/2 whitespace-nowrap rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs text-white shadow-lg"
                :style="tip && `left: ${Math.min(88, Math.max(12, tip.x))}%; bottom: ${tip.y * {{ $height }} / 100 + 30}px`">
                <span class="block text-[11px] text-gray-300" x-text="tip?.t"></span>
                <span class="font-semibold" x-text="tip?.v"></span>
            </div>
        </div>
    </div>
</figure>
