@php
    $naira = fn ($k) => '₦'.number_format($k / 100);
    $t = $figures['totals'];
    $rate = $t['expected_kobo'] ? round($t['collected_kobo'] / $t['expected_kobo'] * 100) : null;
@endphp
<x-page title="All campuses" width="max-w-6xl">
    <p class="text-sm text-gray-600">{{ $group->name }} · {{ count($figures['rows']) }} campuses side by side for the current term. Each campus keeps its own records; switch campus from the side menu to work in one.</p>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Students', number_format($t['students']), 'active across campuses'],
            ['Fees collected', $naira($t['collected_kobo']), $rate !== null ? $rate.'% of '.$naira($t['expected_kobo']).' billed' : 'nothing billed yet'],
            ['Results average', $t['results_average'] !== null ? $t['results_average'].'%' : '—', 'this term, all campuses'],
            ['Staff', number_format($t['staff']), $t['staff_cost_kobo'] ? $naira($t['staff_cost_kobo']).' latest monthly payroll' : 'no payroll run yet'],
        ] as [$label, $value, $hint])
            <div class="surface p-5">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-gray-900">{{ $value }}</p>
                <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
            </div>
        @endforeach
    </div>

    <section class="surface overflow-hidden">
        <div class="border-b border-gray-100 px-5 py-3">
            <h2 class="text-sm font-semibold text-gray-900">Campus by campus</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="data-table w-full">
                <thead><tr><th>Campus</th><th class="text-right">Students</th><th class="text-right">Billed</th><th class="text-right">Collected</th><th>Collection</th><th class="text-right">Results avg</th><th class="text-right">Staff</th><th class="text-right">Payroll</th><th></th></tr></thead>
                <tbody>
                    @foreach ($figures['rows'] as $r)
                        @php($pct = $r['expected_kobo'] ? round($r['collected_kobo'] / $r['expected_kobo'] * 100) : null)
                        <tr>
                            <td><div class="font-medium text-gray-900">{{ $r['school']->campusLabel() }}</div><div class="text-xs text-gray-500">{{ $r['term'] ?? 'No current term' }}</div></td>
                            <td class="text-right tabular-nums">{{ number_format($r['students']) }}</td>
                            <td class="text-right tabular-nums">{{ $naira($r['expected_kobo']) }}</td>
                            <td class="text-right tabular-nums">{{ $naira($r['collected_kobo']) }}</td>
                            <td class="w-36">
                                @if ($pct !== null)
                                    <div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $pct >= 70 ? 'bg-emerald-500' : ($pct >= 40 ? 'bg-amber-500' : 'bg-red-500') }}" style="width: {{ min(100, $pct) }}%"></div></div><span class="text-xs tabular-nums text-gray-600">{{ $pct }}%</span></div>
                                @else<span class="text-xs text-gray-400">—</span>@endif
                            </td>
                            <td class="text-right tabular-nums">{{ $r['results_average'] !== null ? $r['results_average'].'%' : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $r['staff'] }}</td>
                            <td class="text-right tabular-nums">{{ $r['staff_cost_kobo'] ? $naira($r['staff_cost_kobo']) : '—' }}</td>
                            <td class="text-right">
                                @if ($r['school']->id === $currentSchool->id)
                                    <span class="text-xs text-gray-400">you are here</span>
                                @else
                                    <form method="POST" action="{{ route('campus.switch', $r['school']->slug) }}">@csrf<button class="text-xs font-medium text-indigo-700 hover:underline">Open</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="surface overflow-hidden">
        <div class="border-b border-gray-100 px-5 py-3"><h2 class="text-sm font-semibold text-gray-900">Recent transfers between campuses</h2></div>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse ($transfers as $tr)
                <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5">
                    <span>{{ $tr->fromSchool->campusLabel() }} → <b>{{ $tr->toSchool->campusLabel() }}</b> <span class="text-gray-500">· {{ $tr->created_at->format('j M Y') }}{{ $tr->reason ? ' · '.$tr->reason : '' }}</span></span>
                    @if ($tr->balance_kobo > 0)<span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ $naira($tr->balance_kobo) }} still owed</span>@endif
                </li>
            @empty
                <li class="px-5 py-4 text-gray-500">No transfers yet. Move a student from their profile page.</li>
            @endforelse
        </ul>
    </section>
</x-page>
