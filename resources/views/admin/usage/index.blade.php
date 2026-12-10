@php
    $money = fn ($k) => \App\Support\Money::format($k);
    $bar = fn ($used, $allow) => $allow > 0 ? min(100, round($used / $allow * 100)) : ($used > 0 ? 100 : 0);
@endphp
<x-page title="Usage and costs" width="max-w-7xl">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Messages and AI replies per school against the plan allowance, what they cost Figuraid, and the plan revenue for the month. WhatsApp sent from a school's own number is billed to the school by Meta, so it is shown but not costed.</p>
        <form method="GET"><select name="month" class="input" onchange="this.form.submit()" aria-label="Month">
            @foreach ($months as $m)<option value="{{ $m->format('Y-m') }}" @selected($m->format('Y-m') === $month->format('Y-m'))>{{ $m->format('F Y') }}</option>@endforeach
        </select></form>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        @foreach ([['SMS sent', number_format($totals['sms'])], ['WhatsApp, shared number', number_format($totals['whatsapp'])], ['WhatsApp, own numbers', number_format($totals['own'])], ['AI replies', number_format($totals['ai'])], ['Cost / revenue', $money($totals['cost']).' / '.$money($totals['revenue'])]] as [$label, $value])
            <div class="surface p-5"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $label }}</p><p class="mt-2 text-xl font-semibold tabular-nums text-gray-900">{{ $value }}</p></div>
        @endforeach
    </div>

    <section class="surface overflow-hidden">
        <div class="border-b border-gray-100 px-5 py-3">
            <h2 class="text-sm font-semibold text-gray-900">AI providers</h2>
            <p class="text-xs text-gray-500">Tried in this order; one that is rate-limited or down is skipped for a while. Set keys in <code>.env</code> (<code>GEMINI_API_KEY</code>, <code>XAI_API_KEY</code>, <code>ANTHROPIC_API_KEY</code>) and the order in <code>AI_PROVIDERS</code>.</p>
        </div>
        <table class="data-table w-full">
            <thead><tr><th>Provider</th><th>Model</th><th>Status</th><th>Your data</th><th>Student study chat</th></tr></thead>
            <tbody>
                @foreach ($providers as $key => $p)
                    <tr>
                        <td class="font-medium text-gray-900">{{ $p['label'] }}</td>
                        <td class="font-mono text-xs">{{ $p['model'] }}</td>
                        <td>@if (! $p['configured'])<span class="text-gray-400">No key</span>@elseif (\App\Services\Assistant\Llm\FallbackModel::coolingDown($key))<span class="text-amber-700">Resting (rate limit or error)</span>@else<span class="text-emerald-700">Ready</span>@endif</td>
                        <td>{!! $p['trains_on_inputs'] ? '<span class="text-amber-700">May be kept and read to train the provider\'s AI. Children\'s names are replaced before sending.</span>' : 'Not used for training' !!}</td>
                        <td>{!! $p['allows_minors'] && ! $p['trains_on_inputs'] ? '<span class="text-emerald-700">Allowed</span>' : '<span class="text-gray-500">Never used (terms or data use)</span>' !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <div class="surface overflow-x-auto">
        <table class="data-table w-full">
            <thead><tr><th>School</th><th class="text-right">Students</th><th>SMS</th><th>WhatsApp</th><th>AI replies</th><th class="text-right">Cost</th><th class="text-right">Revenue (month)</th><th class="text-right">Cost share</th></tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td><a href="{{ route('admin.schools.show', $r['school']) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $r['school']->name }}</a><div class="text-xs text-gray-500">{{ config('figureedu.plans.'.$r['school']->plan.'.name') }}</div></td>
                        <td class="text-right tabular-nums">{{ number_format($r['students']) }}</td>
                        @foreach (['sms', 'whatsapp', 'ai'] as $k)
                            @php($u = $r[$k])
                            <td class="min-w-40">
                                <div class="flex justify-between text-xs"><span class="tabular-nums {{ $u['used'] > $u['allowance'] ? 'font-semibold text-red-700' : 'text-gray-900' }}">{{ number_format($u['used']) }}</span><span class="text-gray-500">of {{ number_format($u['allowance']) }}</span></div>
                                <div class="mt-1 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $u['used'] > $u['allowance'] ? 'bg-red-500' : 'bg-indigo-600' }}" style="width: {{ $bar($u['used'], $u['allowance']) }}%"></div></div>
                                @if ($k === 'whatsapp' && $u['own'])<div class="mt-1 text-xs text-gray-500">+{{ number_format($u['own']) }} from own number</div>@endif
                                @if ($k === 'ai' && $u['tokens'])<div class="mt-1 text-xs text-gray-500">{{ number_format($u['tokens']) }} tokens</div>@endif
                            </td>
                        @endforeach
                        <td class="text-right tabular-nums">{{ $money($r['cost_kobo']) }}</td>
                        <td class="text-right tabular-nums">{{ $money($r['revenue_kobo']) }}</td>
                        <td class="text-right tabular-nums {{ ($r['cost_share'] ?? 0) > 25 ? 'font-semibold text-red-700' : '' }}">{{ $r['cost_share'] !== null ? $r['cost_share'].'%' : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="text-xs text-gray-500">Revenue is the plan price ÷ {{ config('figureedu.usage.months_per_term') }} months per term. Unit costs and allowances are set in the <a href="{{ route('admin.catalogue.edit') }}" class="text-indigo-700 hover:underline">plans catalogue</a>. A cost share above 25% is flagged.</p>
</x-page>
