<x-page title="Insights" width="max-w-6xl">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Every Monday: students who need help and the weakest subjects, from CA scores, attendance over four weeks, practice quizzes and last term's result.</p>
        <div class="flex items-center gap-2">
            @if ($reports->count() > 1)
                <form method="GET" class="flex items-center gap-2">
                    <select name="week" class="input text-sm" onchange="this.form.submit()" aria-label="Week">
                        @foreach ($reports as $r)<option value="{{ $r->ulid }}" @selected($report?->id === $r->id)>Week of {{ $r->week_starting->format('j M Y') }}</option>@endforeach
                    </select>
                </form>
            @endif
            <form method="POST" action="{{ route('insights.refresh') }}">@csrf<button class="btn btn-primary">Refresh now</button></form>
        </div>
    </div>

    @if (! $report)
        <div class="surface p-10 text-center">
            <p class="text-base font-medium text-gray-900">No insights yet</p>
            <p class="mt-1 text-sm text-gray-600">The first report runs on Monday morning. Press <b>Refresh now</b> to see this week's picture straight away.</p>
        </div>
    @else
        @php($d = $report->data)
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['Students at risk', $d['at_risk_total'], 'of '.$d['students'].' students', $d['at_risk_total'] ? 'text-red-700' : 'text-gray-900'],
                ['CA average so far', $d['school_average'] !== null ? $d['school_average'].'%' : '—', $d['scored'].' students scored', 'text-gray-900'],
                ['Attendance, 4 weeks', $d['attendance_rate'] !== null ? $d['attendance_rate'].'%' : '—', 'present or late', 'text-gray-900'],
                ['Practice quizzes', $d['practice_average'] !== null ? $d['practice_average'].'%' : '—', 'average score, 4 weeks', 'text-gray-900'],
            ] as [$label, $value, $hint, $tone])
                <div class="surface p-5">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ $label }}</p>
                    <p class="mt-2 text-2xl font-semibold tabular-nums {{ $tone }}">{{ $value }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
                </div>
            @endforeach
        </div>

        <section class="surface p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-semibold text-gray-900">This week's briefing</h2>
                <span class="text-xs text-gray-500">Week of {{ $report->week_starting->format('j M Y') }} · {{ $report->written_by === 'rules' ? 'written from rules (AI unavailable)' : 'written by AI from the figures below' }} · {{ $report->updated_at->diffForHumans() }}</span>
            </div>
            <div class="prose prose-sm mt-3 max-w-none text-gray-700">{!! nl2br(e($report->summary)) !!}</div>
        </section>

        <div class="grid gap-6 lg:grid-cols-5">
            <section class="surface overflow-hidden lg:col-span-3">
                <div class="border-b border-gray-100 px-5 py-3">
                    <h2 class="text-sm font-semibold text-gray-900">Students at risk</h2>
                    <p class="text-xs text-gray-500">Ranked by how many warning signs they show. Click a name to open the student.</p>
                </div>
                <table class="data-table w-full">
                    <thead><tr><th>Student</th><th>Why</th><th class="text-right">CA</th></tr></thead>
                    <tbody>
                        @forelse ($d['at_risk'] as $r)
                            <tr>
                                <td><a href="{{ route('students.show', $r['student']) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $r['name'] }}</a><div class="text-xs text-gray-500">{{ $r['arm'] }}</div></td>
                                <td>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($r['reasons'] as $reason)<span class="rounded-full bg-red-50 px-2 py-0.5 text-xs text-red-700">{{ $reason }}</span>@endforeach
                                    </div>
                                    @if ($r['weak_subjects'])<div class="mt-1 text-xs text-gray-500">Weak in {{ implode(', ', $r['weak_subjects']) }}</div>@endif
                                </td>
                                <td class="text-right tabular-nums">{{ $r['average'] !== null ? $r['average'].'%' : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-gray-500">No student meets the at-risk threshold this week.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                @if ($d['at_risk_total'] > count($d['at_risk']))<p class="px-5 py-3 text-xs text-gray-500">Showing the first {{ count($d['at_risk']) }} of {{ $d['at_risk_total'] }}.</p>@endif
            </section>

            <div class="space-y-6 lg:col-span-2">
                <section class="surface overflow-hidden">
                    <div class="border-b border-gray-100 px-5 py-3">
                        <h2 class="text-sm font-semibold text-gray-900">Weak class subjects</h2>
                        <p class="text-xs text-gray-500">Class averages under 50% so far this term.</p>
                    </div>
                    <table class="data-table w-full">
                        <thead><tr><th>Class and subject</th><th class="text-right">Avg.</th><th class="text-right">Below 50</th></tr></thead>
                        <tbody>
                            @forelse ($d['weak_subjects'] as $w)
                                <tr><td><span class="font-medium text-gray-900">{{ $w['subject'] }}</span><div class="text-xs text-gray-500">{{ $w['arm'] }}</div></td><td class="text-right tabular-nums text-red-700">{{ $w['average'] }}%</td><td class="text-right tabular-nums">{{ $w['below'] }}/{{ $w['students'] }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-gray-500">No class subject is averaging under 50%.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>

                <section class="surface p-5">
                    <h2 class="text-sm font-semibold text-gray-900">Subjects across the school</h2>
                    <ul class="mt-3 space-y-2">
                        @forelse (array_slice($d['subjects'], 0, 8) as $s)
                            <li class="text-sm">
                                <div class="flex justify-between"><span class="text-gray-700">{{ $s['subject'] }}</span><span class="tabular-nums text-gray-900">{{ $s['average'] }}%</span></div>
                                <div class="mt-1 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $s['average'] < 50 ? 'bg-red-500' : ($s['average'] < 65 ? 'bg-amber-500' : 'bg-indigo-600') }}" style="width: {{ min(100, $s['average']) }}%"></div></div>
                            </li>
                        @empty
                            <li class="text-sm text-gray-500">No CA scores yet this term.</li>
                        @endforelse
                    </ul>
                    @if ($d['practice_subjects'])
                        <h3 class="mt-5 text-xs font-medium uppercase tracking-wide text-gray-500">Practice quizzes by subject</h3>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach (array_slice($d['practice_subjects'], 0, 5) as $p)
                                <li class="flex justify-between"><span class="text-gray-700">{{ $p['subject'] }}</span><span class="tabular-nums">{{ $p['average'] }}% · {{ $p['attempts'] }} tries</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>
        </div>
    @endif
</x-page>
