@php
    $user = auth()->user();
    $hour = (int) now()->setTimezone(config('figureedu.timezone'))->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $first = \Illuminate\Support\Str::of($user->name)->replaceMatches('/^(Mr|Mrs|Miss|Ms|Dr|Chief|Prof|Engr|Pastor|Rev)\.?\s+/i', '')->before(' ');
    $m = fn ($k) => \App\Support\Money::format($k);
    $n = fn ($k) => \App\Support\Viz::naira($k);
    $r = $insights['range'] ?? null;
    $vs = $r ? 'vs previous '.($r['key'] === 'term' ? 'period' : strtolower(str_replace('Last ', '', $r['label']))) : '';
    $tone = [
        'critical' => ['bar' => 'var(--viz-critical)', 'icon' => '!', 'name' => 'Urgent'],
        'serious' => ['bar' => 'var(--viz-serious)', 'icon' => '↑', 'name' => 'High'],
        'warning' => ['bar' => 'var(--viz-warning)', 'icon' => '•', 'name' => 'Waiting'],
        'good' => ['bar' => 'var(--viz-good)', 'icon' => '✓', 'name' => 'Ready'],
    ];
    $widgets = array_filter([
        'money' => isset($insights['collections']) ? 'Money received' : null,
        'attendance' => isset($insights['attendance']) ? 'Attendance rate' : null,
        'fees_by_class' => isset($insights['fees_by_class']) && $insights['fees_by_class']->isNotEmpty() ? 'Fees by class' : null,
        'funnel' => isset($insights['funnel']) ? 'Admissions funnel' : null,
        'subjects' => isset($insights['subjects']) && $insights['subjects']->isNotEmpty() ? 'Average score by subject' : null,
        'debtors' => isset($stats['fees']) && $stats['fees']['top_debtors']->isNotEmpty() ? 'Top debtors' : null,
        'staff' => isset($stats['staff']) ? 'Staff today' : null,
        'enrolment' => isset($stats['enrolment']) && $stats['enrolment']['by_class']->isNotEmpty() ? 'Enrolment by class' : null,
    ]);
@endphp
<x-app-layout>
    <x-slot name="title">Dashboard</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-900">{{ $greeting }}, {{ $first }}</h2>
                <p class="mt-0.5 text-sm text-gray-500">{{ now()->setTimezone(config('figureedu.timezone'))->format('l j F Y') }} · {{ $school->name }}
                    @if ($roles->isNotEmpty()) · {{ $roles->map(fn ($r) => config('figureedu.school_roles.'.$r, $r))->join(', ') }}@endif</p>
            </div>
            @if ($r && (isset($insights['collections']) || isset($insights['attendance']) || isset($insights['funnel'])))
                <nav class="flex items-center gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="Period">
                    @foreach (\App\Services\Dashboard\Analytics::RANGES as $key => $label)
                        <a href="{{ route('dashboard', ['range' => $key]) }}" @class(['rounded-md px-3 py-1.5 font-medium',
                            'bg-white text-gray-900 shadow-sm' => $r['key'] === $key, 'text-gray-600 hover:text-gray-900' => $r['key'] !== $key])
                            @if ($r['key'] === $key) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
    </x-slot>

    <div class="py-6 sm:py-8" x-data="dashboardLayout(@js(array_keys($widgets)))">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($school->isReadOnly())
                <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">This school is in read-only mode until the FigureEdu invoice is paid. Nothing has been deleted.</p>
            @endif
            @if (session('status'))
                <p class="rounded-md bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</p>
            @endif

            @if (isset($stats['term']))
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                    <span class="font-medium text-gray-900">{{ $stats['term']->name }}, {{ $stats['term']->academicSession->name }}</span>
                    @isset($insights['term_week'])
                        <span class="flex items-center gap-2 text-gray-600">Week {{ $insights['term_week']['week'] }} of {{ $insights['term_week']['weeks'] }}
                            <span class="inline-block h-1.5 w-32 rounded-full bg-gray-200" role="meter" aria-valuenow="{{ $insights['term_week']['pct'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Term progress">
                                <span class="block h-1.5 rounded-full bg-gray-700" style="width: {{ $insights['term_week']['pct'] }}%"></span></span></span>
                    @endisset
                    @if ($widgets)
                        <button type="button" class="ms-auto inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-gray-600 hover:bg-white hover:text-gray-900" @click="editing = !editing" :aria-expanded="editing">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10" /></svg> Customise
                        </button>
                    @endif
                </div>
                <div x-show="editing" x-cloak class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200">
                    <p class="text-sm font-medium">Show on my dashboard</p>
                    <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                        @foreach ($widgets as $key => $label)
                            <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-gray-300" :checked="!hidden.includes('{{ $key }}')" @change="toggle('{{ $key }}')"> {{ $label }}</label>
                        @endforeach
                    </div>
                    <p class="mt-2 text-xs text-gray-500">Saved on this device. Drag a card by its title to change the order.</p>
                </div>
            @endif

            @if ($staff && $school->hasModule('staff_attendance') && $user->can('staff_attendance.self'))
                <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-tour="clock-in">
                    <div>
                        <h3 class="font-medium text-gray-900">Today</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            @if (! $clock?->clock_in) You have not clocked in yet.
                            @elseif (! $clock->clock_out) Clocked in at {{ $clock->clock_in }}{{ $clock->status === 'late' ? ' (late)' : '' }}.
                            @else In {{ $clock->clock_in }}, out {{ $clock->clock_out }}. @endif
                        </p>
                    </div>
                    @unless ($clock?->clock_out)
                        <form method="POST" action="{{ route('staff-attendance.clock') }}">@csrf<x-primary-button>{{ $clock?->clock_in ? 'Clock out' : 'Clock in' }}</x-primary-button></form>
                    @endunless
                </div>
            @endif

            @if ($checklist && collect($checklist)->contains('done', false))
                @php($done = collect($checklist)->where('done', true)->count())
                <x-card title="Getting started" :subtitle="$done.' of '.count($checklist).' done'" data-tour="getting-started" class="ring-1 ring-gray-200">
                    <div class="h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full bg-green-600" style="width: {{ round($done / count($checklist) * 100) }}%"></div></div>
                    <ul class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                        @foreach ($checklist as $step)
                            <li class="flex items-center gap-2">
                                <span aria-hidden="true" @class(['inline-flex h-5 w-5 items-center justify-center rounded-full text-xs', 'bg-green-600 text-white' => $step['done'], 'border border-gray-300' => ! $step['done']])>{{ $step['done'] ? '✓' : '' }}</span>
                                @if (! $step['done'] && $step['url'])<a href="{{ $step['url'] }}" class="text-indigo-700 hover:underline">{{ $step['label'] }}</a>
                                @else<span @class(['text-gray-500 line-through' => $step['done']])>{{ $step['label'] }}</span>@endif
                                <span class="sr-only">{{ $step['done'] ? '(done)' : '(to do)' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($stats)
                {{-- Headline figures --}}
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-tour="dashboard-figures">
                    @isset($insights['collections'])
                        @php($c = $insights['collections'])
                        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
                            <p class="text-sm text-gray-600">Received · {{ strtolower($r['label']) }}</p>
                            <p class="mt-1 text-3xl font-semibold tracking-tight text-gray-900">{{ $n($c['total']) }}</p>
                            @include('dashboard._delta', ['change' => $c['change'], 'unit' => '%', 'vs' => $vs])
                            <x-viz.spark :values="array_column($c['series'], 'value')" class="mt-3 h-8 w-full" />
                            <p class="mt-1 text-xs text-gray-500">Payments today: {{ $m($stats['fees']['today_kobo']) }} · {{ $stats['fees']['today_count'] }} {{ Str::plural('payment', $stats['fees']['today_count']) }}</p>
                        </div>
                    @endisset
                    @isset($stats['fees'])
                        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
                            <p class="text-sm text-gray-600">Collected this term</p>
                            <p class="mt-1 text-3xl font-semibold tracking-tight text-gray-900">{{ $stats['fees']['rate'] !== null ? $stats['fees']['rate'].'%' : '—' }}</p>
                            <p class="text-sm text-gray-600">{{ $m($stats['fees']['collected']) }} of {{ $n($stats['fees']['expected']) }}</p>
                            @if ($stats['fees']['rate'] !== null)
                                <div class="mt-3 h-2 rounded-full bg-gray-100" role="meter" aria-valuenow="{{ $stats['fees']['rate'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Collection rate">
                                    <div class="h-2 rounded-full" style="width: {{ min(100, $stats['fees']['rate']) }}%; background: var(--viz-1)"></div>
                                </div>
                            @endif
                            <p class="mt-2 text-xs text-gray-500">{{ $n(max(0, $stats['fees']['expected'] - $stats['fees']['collected'])) }} outstanding{{ isset($insights['unpaid_families']) ? ' · '.$insights['unpaid_families'].' paid nothing yet' : '' }}
                                @if ($stats['fees']['pending_approval']) · <a href="{{ route('fees.payments', ['status' => 'pending_approval']) }}" class="text-amber-700 underline">{{ $stats['fees']['pending_approval'] }} to approve</a>@endif</p>
                        </div>
                    @endisset
                    @isset($stats['attendance'])
                        @php($a = $insights['attendance'] ?? null)
                        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
                            <p class="text-sm text-gray-600">Attendance today</p>
                            <p class="mt-1 text-3xl font-semibold tracking-tight text-gray-900">{{ $stats['attendance']['today'] !== null ? $stats['attendance']['today'].'%' : '—' }}</p>
                            <p class="text-sm text-gray-600">{{ $stats['attendance']['registers_taken'] }} of {{ $stats['attendance']['registers_expected'] }} registers · {{ $stats['attendance']['today_absent'] }} absent</p>
                            @if ($a)
                                <p class="mt-2 text-xs text-gray-500">{{ $r['label'] }}: {{ $a['rate'] !== null ? $a['rate'].'%' : '—' }}</p>
                                @include('dashboard._delta', ['change' => $a['points'], 'unit' => ' pts', 'vs' => $vs])
                            @endif
                        </div>
                    @endisset
                    @isset($stats['enrolment'])
                        <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
                            <p class="text-sm text-gray-600">Students</p>
                            <p class="mt-1 text-3xl font-semibold tracking-tight text-gray-900">{{ number_format($stats['enrolment']['total']) }}</p>
                            <p class="text-sm text-gray-600">in {{ $stats['enrolment']['by_class']->count() }} classes</p>
                            @isset($insights['enquiries'])
                                <p class="mt-2 text-xs text-gray-500">{{ $insights['enquiries']['count'] }} new {{ Str::plural('enquiry', $insights['enquiries']['count']) }} · {{ $insights['funnel']['open'] }} open</p>
                                @include('dashboard._delta', ['change' => $insights['enquiries']['change'], 'unit' => '%', 'vs' => $vs])
                            @endisset
                            @isset($stats['results'])
                                <p class="mt-1 text-xs text-gray-500">Results: {{ $stats['results']['published'] }} of {{ $stats['results']['arms'] }} classes published{{ $stats['results']['approved'] ? ', '.$stats['results']['approved'].' approved' : '' }}</p>
                            @endisset
                        </div>
                    @endisset
                </div>
            @endif

            {{-- Needs attention, like a board column --}}
            @if ($attention)
                <section aria-labelledby="attention-h">
                    <h3 id="attention-h" class="mb-2 text-sm font-semibold text-gray-900">Needs attention <span class="ms-1 rounded-full bg-gray-200 px-2 py-0.5 text-xs font-medium text-gray-700">{{ count($attention) }}</span></h3>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($attention as $item)
                            @php($t = $tone[$item['tone']] ?? $tone['warning'])
                            <a href="{{ $item['url'] }}" class="group flex items-center gap-3 overflow-hidden rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 hover:ring-gray-300">
                                <span class="h-10 w-1 shrink-0 rounded-full" style="background: {{ $t['bar'] }}" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium text-gray-900 group-hover:underline">{{ $item['label'] }}</span>
                                    <span class="block truncate text-xs text-gray-500">{{ $item['hint'] }}</span>
                                </span>
                                <span class="text-right">
                                    <span class="block text-xl font-semibold tabular-nums text-gray-900">{{ $item['count'] }}</span>
                                    <span class="inline-flex items-center gap-1 text-[11px] font-medium text-gray-600"><span aria-hidden="true" class="inline-flex h-3.5 w-3.5 items-center justify-center rounded-full text-[9px] text-white" style="background: {{ $t['bar'] }}">{{ $t['icon'] }}</span>{{ $t['name'] }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Widgets --}}
            @if ($widgets)
                <div class="grid gap-6 lg:grid-cols-2" x-ref="grid">
                    @isset($widgets['money'])
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200 lg:col-span-2" data-widget="money" x-show="shown('money')" :style="order('money')">
                            <header class="mb-4 flex flex-wrap items-baseline justify-between gap-2" draggable="true" @dragstart="drag('money')" @dragover.prevent @drop="drop('money')">
                                <div><h3 class="cursor-move font-semibold text-gray-900">Money received</h3>
                                    <p class="text-xs text-gray-500">{{ $insights['range']['weekly'] ? 'Per week' : 'Per day' }}, {{ strtolower($r['label']) }} · {{ $insights['collections']['count'] }} payments</p></div>
                                <a href="{{ route('fees.payments') }}" class="text-sm text-indigo-700 hover:underline">All payments</a>
                            </header>
                            <x-viz.columns :data="$insights['collections']['series']" name="Money received" :axis="fn ($v) => $n($v)" :tip="fn ($v) => $m($v)" />
                        </section>
                    @endisset

                    @isset($widgets['attendance'])
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-widget="attendance" x-show="shown('attendance')" :style="order('attendance')">
                            <header class="mb-4 flex items-baseline justify-between gap-2" draggable="true" @dragstart="drag('attendance')" @dragover.prevent @drop="drop('attendance')">
                                <div><h3 class="cursor-move font-semibold text-gray-900">Attendance rate</h3><p class="text-xs text-gray-500">Present or late, each school day · {{ strtolower($r['label']) }}</p></div>
                                <a href="{{ route('attendance.index') }}" class="text-sm text-indigo-700 hover:underline">Registers</a>
                            </header>
                            <x-viz.line :data="$insights['attendance']['series']" :min="60" :max="100" :height="240" suffix="%" name="Attendance rate" :target="90" />
                        </section>
                    @endisset

                    @isset($widgets['fees_by_class'])
                        @php($fbc = $insights['fees_by_class'])
                        @php($fmax = max(1, $fbc->max('expected')))
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-widget="fees_by_class" x-show="shown('fees_by_class')" :style="order('fees_by_class')" x-data="{ tip: null }">
                            <header class="mb-3 flex flex-wrap items-baseline justify-between gap-2" draggable="true" @dragstart="drag('fees_by_class')" @dragover.prevent @drop="drop('fees_by_class')">
                                <div><h3 class="cursor-move font-semibold text-gray-900">Fees by class</h3><p class="text-xs text-gray-500">This term</p></div>
                                <div class="flex items-center gap-3 text-xs text-gray-600">
                                    <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: var(--viz-1)"></span>Collected</span>
                                    <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: var(--viz-2)"></span>Outstanding</span>
                                </div>
                            </header>
                            <ul class="space-y-2 text-sm">
                                @foreach ($fbc as $row)
                                    <li class="grid grid-cols-[5.5rem_1fr_4.5rem] items-center gap-3" @mouseenter="tip = {{ $loop->index }}" @mouseleave="tip = null">
                                        <span class="truncate text-gray-700">{{ $row['class']->name }}</span>
                                        <span class="relative flex h-3.5 gap-[2px]" style="width: {{ max(4, $row['expected'] / $fmax * 100) }}%">
                                            <span class="h-full rounded-s" style="width: {{ $row['collected'] / max(1, $row['expected']) * 100 }}%; background: var(--viz-1)"></span>
                                            <span class="h-full flex-1 rounded-e" style="background: var(--viz-2)"></span>
                                            <span x-show="tip === {{ $loop->index }}" x-cloak class="pointer-events-none absolute bottom-full left-0 z-10 mb-1 whitespace-nowrap rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs text-white shadow-lg">
                                                {{ $row['class']->name }}: {{ $m($row['collected']) }} collected · {{ $m($row['outstanding']) }} outstanding ({{ round($row['collected'] / max(1, $row['expected']) * 100) }}%)
                                            </span>
                                        </span>
                                        <span class="text-right text-xs tabular-nums text-gray-600">{{ $n($row['outstanding']) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="mt-3 text-xs text-gray-500">Right column: still owed. <a href="{{ route('fees.debtors') }}" class="text-indigo-700 underline">Debtors list</a></p>
                        </section>
                    @endisset

                    @isset($widgets['funnel'])
                        @php($f = $insights['funnel'])
                        @php($ramp = ['#84b9f3', '#519ced', '#257de0', '#1b64be', '#0f4a96'])
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-widget="funnel" x-show="shown('funnel')" :style="order('funnel')">
                            <header class="mb-3 flex items-baseline justify-between gap-2" draggable="true" @dragstart="drag('funnel')" @dragover.prevent @drop="drop('funnel')">
                                <div><h3 class="cursor-move font-semibold text-gray-900">Admissions funnel</h3>
                                    <p class="text-xs text-gray-500">Enquiries {{ $f['all_time'] ? 'all time (none in this period)' : 'made '.strtolower($r['label']) }}{{ $f['conversion'] !== null ? ' · '.$f['conversion'].'% enrolled' : '' }}</p></div>
                                <a href="{{ route('enquiries.index') }}" class="text-sm text-indigo-700 hover:underline">Board</a>
                            </header>
                            <ol class="space-y-2 text-sm">
                                @foreach ($f['steps'] as $i => $s)
                                    <li class="grid grid-cols-[5.5rem_1fr_4rem] items-center gap-3">
                                        <span class="text-gray-700">{{ $s['label'] }}</span>
                                        <span class="h-6 rounded" style="width: {{ max(2, $s['pct']) }}%; background: {{ $ramp[$i] }}" title="{{ $s['value'] }} families"></span>
                                        <span class="text-right tabular-nums"><span class="font-semibold text-gray-900">{{ $s['value'] }}</span> <span class="text-xs text-gray-500">{{ $s['pct'] }}%</span></span>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endisset

                    @isset($widgets['subjects'])
                        @php($subj = $insights['subjects'])
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-widget="subjects" x-show="shown('subjects')" :style="order('subjects')">
                            <header class="mb-3 flex items-baseline justify-between gap-2" draggable="true" @dragstart="drag('subjects')" @dragover.prevent @drop="drop('subjects')">
                                <div><h3 class="cursor-move font-semibold text-gray-900">Average score by subject</h3><p class="text-xs text-gray-500">This term, all classes · out of 100</p></div>
                                <a href="{{ route('results.home') }}" class="text-sm text-indigo-700 hover:underline">Results</a>
                            </header>
                            <ul class="space-y-1.5 text-sm">
                                @foreach ($subj->take(6)->concat($subj->count() > 9 ? [null] : [])->concat($subj->count() > 6 ? $subj->slice(max(6, $subj->count() - 3)) : []) as $s)
                                    @if ($s === null)
                                        <li class="py-0.5 text-center text-xs text-gray-400">…</li>
                                    @else
                                        <li class="grid grid-cols-[8rem_1fr_3rem] items-center gap-3">
                                            <span class="truncate text-gray-700">{{ $s['label'] }}</span>
                                            <span class="h-3 rounded-e" style="width: {{ $s['value'] }}%; background: var(--viz-1)"></span>
                                            <span class="text-right tabular-nums font-medium text-gray-900">{{ $s['value'] }}</span>
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        </section>
                    @endisset

                    @isset($widgets['debtors'])
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-widget="debtors" x-show="shown('debtors')" :style="order('debtors')">
                            <header class="mb-3 flex items-baseline justify-between" draggable="true" @dragstart="drag('debtors')" @dragover.prevent @drop="drop('debtors')">
                                <h3 class="cursor-move font-semibold text-gray-900">Top debtors</h3>
                                <a href="{{ route('fees.debtors') }}" class="text-sm text-indigo-700 hover:underline">All debtors</a>
                            </header>
                            <ul class="divide-y divide-gray-100 text-sm">
                                @foreach ($stats['fees']['top_debtors'] as $d)
                                    <li class="flex justify-between gap-3 py-2">
                                        <a href="{{ route('fees.students.show', $d['student']) }}" class="text-indigo-700 hover:underline">{{ $d['student']->fullName() }} <span class="text-gray-500">· {{ $d['arm'] }}</span></a>
                                        <span class="whitespace-nowrap font-medium tabular-nums">{{ $m($d['balance']) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endisset

                    @isset($widgets['staff'])
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-widget="staff" x-show="shown('staff')" :style="order('staff')">
                            <header class="mb-3" draggable="true" @dragstart="drag('staff')" @dragover.prevent @drop="drop('staff')"><h3 class="cursor-move font-semibold text-gray-900">Staff today</h3></header>
                            <dl class="grid grid-cols-2 gap-4 text-sm">
                                <div><dt class="text-gray-600">Clocked in</dt><dd class="text-2xl font-semibold">{{ $stats['staff']['present_today'] }} <span class="text-sm font-normal text-gray-500">/ {{ $stats['staff']['active'] }}</span></dd></div>
                                <div><dt class="text-gray-600">On leave</dt><dd class="text-2xl font-semibold">{{ $stats['staff']['on_leave'] }}</dd></div>
                                <div><dt class="text-gray-600">Late this week</dt><dd class="text-2xl font-semibold">{{ $stats['staff']['late_this_week'] }}</dd></div>
                                <div><dt class="text-gray-600">Waiting for a decision</dt>
                                    <dd><a class="text-indigo-700 underline" href="{{ route('leave.index') }}">{{ $stats['staff']['pending_leave'] }} leave</a>,
                                        <a class="text-indigo-700 underline" href="{{ route('lesson-notes.index', ['status' => 'submitted']) }}">{{ $stats['staff']['notes_waiting'] }} lesson notes</a></dd></div>
                            </dl>
                        </section>
                    @endisset

                    @isset($widgets['enrolment'])
                        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200" data-widget="enrolment" x-show="shown('enrolment')" :style="order('enrolment')">
                            <header class="mb-3 flex items-baseline justify-between" draggable="true" @dragstart="drag('enrolment')" @dragover.prevent @drop="drop('enrolment')">
                                <h3 class="cursor-move font-semibold text-gray-900">Enrolment by class</h3>
                                <span class="text-xs text-gray-500">{{ number_format($stats['enrolment']['total']) }} students</span>
                            </header>
                            <ul class="space-y-1.5 text-sm">
                                @foreach ($stats['enrolment']['by_class'] as $row)
                                    <li class="grid grid-cols-[5.5rem_1fr_2.5rem] items-center gap-3">
                                        <span class="truncate text-gray-700">{{ $row['class']->name }}</span>
                                        <span class="h-3 rounded-e" style="width: {{ max(2, round($row['count'] / max(1, $stats['enrolment']['max']) * 100)) }}%; background: var(--viz-1)"></span>
                                        <span class="text-right tabular-nums">{{ $row['count'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endisset
                </div>
            @endif

            @if ($work)
                <section aria-labelledby="shortcuts-h">
                    <h3 id="shortcuts-h" class="mb-2 text-sm font-semibold text-gray-900">Shortcuts</h3>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-tour="my-work">
                        @foreach ($work as [$label, $url, $hint])
                            <a href="{{ $url }}" class="block rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 hover:ring-gray-300">
                                <span class="font-medium text-gray-900">{{ $label }}</span>
                                <span class="mt-0.5 block text-sm text-gray-600">{{ $hint }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            <p class="text-xs text-gray-500">{{ config('figureedu.plans.'.$school->plan.'.name') }} plan ·
                {{ $school->modules->where('enabled', true)->map(fn ($mod) => config('figureedu.modules.'.$mod->module.'.name', $mod->module))->join(', ') }}</p>
        </div>
    </div>

    @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            function dashboardLayout(keys) {
                const k = 'figureedu.dashboard.' + @js($school->id . '.' . $user->id);
                const saved = JSON.parse(localStorage.getItem(k) || '{}');
                return {
                    editing: false,
                    hidden: saved.hidden || [],
                    sort: (saved.sort || []).filter(x => keys.includes(x)).concat(keys.filter(x => !(saved.sort || []).includes(x))),
                    dragging: null,
                    save() { localStorage.setItem(k, JSON.stringify({ hidden: this.hidden, sort: this.sort })); },
                    shown(key) { return !this.hidden.includes(key); },
                    toggle(key) { this.hidden = this.shown(key) ? [...this.hidden, key] : this.hidden.filter(x => x !== key); this.save(); },
                    order(key) { return 'order: ' + this.sort.indexOf(key); },
                    drag(key) { this.dragging = key; },
                    drop(key) {
                        if (!this.dragging || this.dragging === key) return;
                        const s = this.sort.filter(x => x !== this.dragging);
                        s.splice(s.indexOf(key), 0, this.dragging);
                        this.sort = s; this.dragging = null; this.save();
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
