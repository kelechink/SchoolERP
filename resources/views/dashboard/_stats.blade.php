@php($m = fn ($k) => \App\Support\Money::format($k))
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-tour="dashboard-figures">
    @isset($stats['fees'])
        <div class="bg-white shadow-sm rounded-lg p-5">
            <p class="text-sm text-gray-600">Collected this term</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $m($stats['fees']['collected']) }}</p>
            <p class="text-sm text-gray-600">of {{ $m($stats['fees']['expected']) }} expected</p>
            @if ($stats['fees']['rate'] !== null)
                <div class="mt-3 h-2 rounded-full bg-gray-100" role="meter" aria-valuenow="{{ $stats['fees']['rate'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Collection rate">
                    <div class="h-2 rounded-full bg-green-600" style="width: {{ min(100, $stats['fees']['rate']) }}%"></div>
                </div>
                <p class="mt-1 text-xs text-gray-600">{{ $stats['fees']['rate'] }}% collected</p>
            @endif
        </div>
        <div class="bg-white shadow-sm rounded-lg p-5">
            <p class="text-sm text-gray-600">Payments today</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $m($stats['fees']['today_kobo']) }}</p>
            <p class="text-sm text-gray-600">{{ $stats['fees']['today_count'] }} {{ Str::plural('payment', $stats['fees']['today_count']) }}</p>
            @if ($stats['fees']['pending_approval'])
                <a href="{{ route('fees.payments', ['status' => 'pending_approval']) }}" class="mt-2 inline-block text-xs text-amber-700 underline">{{ $stats['fees']['pending_approval'] }} waiting for approval</a>
            @endif
        </div>
    @endisset
    @isset($stats['attendance'])
        <div class="bg-white shadow-sm rounded-lg p-5">
            <p class="text-sm text-gray-600">Attendance today</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $stats['attendance']['today'] !== null ? $stats['attendance']['today'].'%' : '—' }}</p>
            <p class="text-sm text-gray-600">{{ $stats['attendance']['registers_taken'] }} of {{ $stats['attendance']['registers_expected'] }} registers taken · {{ $stats['attendance']['today_absent'] }} absent</p>
            <p class="text-xs text-gray-500">Term: {{ $stats['attendance']['term'] !== null ? $stats['attendance']['term'].'%' : '—' }}</p>
        </div>
    @endisset
    @isset($stats['enrolment'])
        <div class="bg-white shadow-sm rounded-lg p-5">
            <p class="text-sm text-gray-600">Students</p>
            <p class="mt-1 text-2xl font-semibold text-gray-900">{{ number_format($stats['enrolment']['total']) }}</p>
            @isset($stats['results'])
                <p class="text-sm text-gray-600">Results: {{ $stats['results']['published'] }} of {{ $stats['results']['arms'] }} classes published{{ $stats['results']['approved'] ? ', '.$stats['results']['approved'].' approved' : '' }}</p>
            @endisset
        </div>
    @endisset
</div>

<div class="grid gap-6 lg:grid-cols-2">
    @if (isset($stats['fees']) && $stats['fees']['top_debtors']->isNotEmpty())
        <x-card title="Top debtors">
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($stats['fees']['top_debtors'] as $d)
                    <li class="flex justify-between gap-3 py-2">
                        <a href="{{ route('fees.students.show', $d['student']) }}" class="text-indigo-700 hover:underline">{{ $d['student']->fullName() }} <span class="text-gray-500">· {{ $d['arm'] }}</span></a>
                        <span class="font-medium whitespace-nowrap">{{ $m($d['balance']) }}</span>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('fees.debtors') }}" class="mt-3 inline-block text-sm text-indigo-700 underline">All debtors</a>
        </x-card>
    @endif

    @isset($stats['staff'])
        <x-card title="Staff today">
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-gray-600">Clocked in</dt><dd class="text-lg font-semibold">{{ $stats['staff']['present_today'] }} / {{ $stats['staff']['active'] }}</dd></div>
                <div><dt class="text-gray-600">On leave</dt><dd class="text-lg font-semibold">{{ $stats['staff']['on_leave'] }}</dd></div>
                <div><dt class="text-gray-600">Late this week</dt><dd class="text-lg font-semibold">{{ $stats['staff']['late_this_week'] }}</dd></div>
                <div><dt class="text-gray-600">Waiting for a decision</dt>
                    <dd>
                        <a class="text-indigo-700 underline" href="{{ route('leave.index') }}">{{ $stats['staff']['pending_leave'] }} leave</a>,
                        <a class="text-indigo-700 underline" href="{{ route('lesson-notes.index', ['status' => 'submitted']) }}">{{ $stats['staff']['notes_waiting'] }} lesson notes</a>
                    </dd>
                </div>
            </dl>
        </x-card>
    @endisset

    @if (isset($stats['enrolment']) && $stats['enrolment']['by_class']->isNotEmpty())
        <x-card title="Enrolment by class">
            <table class="w-full text-sm">
                <tbody>
                    @foreach ($stats['enrolment']['by_class'] as $row)
                        <tr>
                            <td class="py-1 pr-3 whitespace-nowrap text-gray-700">{{ $row['class']->name }}</td>
                            <td class="py-1 w-full">
                                <div class="h-3 rounded-sm bg-indigo-500" style="width: {{ max(2, round($row['count'] / max(1, $stats['enrolment']['max']) * 100)) }}%"></div>
                            </td>
                            <td class="py-1 pl-3 text-right tabular-nums">{{ $row['count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-card>
    @endif
</div>
