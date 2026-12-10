@php($m = fn ($k) => \App\Support\Money::format($k))
<x-portal :title="$student->first_name.' '.$student->last_name">
    <p class="text-sm text-gray-600 -mt-3">{{ $arm?->label() }} · {{ $student->admission_no }}</p>

    <section class="bg-white rounded-lg shadow-sm p-4 space-y-2">
        <h2 class="font-medium">Fees</h2>
        @if ($balance > 0)
            <p>Balance: <strong class="text-red-700">{{ $m($balance) }}</strong></p>
            @if ($openInvoice?->instalments?->isNotEmpty())
                <p class="text-sm text-gray-600">Instalments: @foreach ($openInvoice->instalments as $i){{ $i->due_on->format('j M') }} {{ $m($i->amount_kobo) }}@if (! $loop->last), @endif @endforeach</p>
            @endif
            @if ($payLink && $currentSchool->hasModule('online_payments'))
                <a href="{{ $payLink }}" class="block text-center rounded-md bg-green-600 text-white py-3 font-semibold">Pay now</a>
            @endif
            @if ($student->dedicatedAccount?->account_number)
                <p class="text-sm">Or transfer to <strong>{{ $student->dedicatedAccount->bank_name }} {{ $student->dedicatedAccount->account_number }}</strong> ({{ $student->dedicatedAccount->account_name }}). It is recorded automatically.</p>
            @endif
        @else
            <p class="text-green-700">All fees paid{{ $balance < 0 ? '. Credit: '.$m(-$balance) : '' }}. Thank you.</p>
        @endif
        @if ($payments->isNotEmpty())
            <details class="text-sm"><summary class="cursor-pointer text-indigo-700">Receipts</summary>
                <ul class="mt-2 space-y-1">@foreach ($payments as $p)<li>{{ $p->paid_at?->format('j M Y') }} · {{ $m($p->amount_kobo) }} · <a class="underline" href="{{ route('portal.receipt', $p) }}">{{ $p->receipt_no }}</a></li>@endforeach</ul>
            </details>
        @endif
    </section>

    <section class="bg-white rounded-lg shadow-sm p-4">
        <h2 class="font-medium mb-2">Results</h2>
        @forelse ($results as $r)
            <a class="flex justify-between py-2 border-b last:border-0 text-sm" href="{{ route('portal.result', [$student, $r->term]) }}">
                <span>{{ $r->term->label() }}</span><span>@if ($access !== 'none')Average {{ number_format($r->average, 1) }}@else<span class="text-gray-500">Locked</span>@endif ›</span>
            </a>
        @empty
            <p class="text-sm text-gray-600">No results published yet.</p>
        @endforelse
        @if ($access === 'none' && $results->isNotEmpty())<p class="text-sm text-amber-700 mt-2">Results open once fees are cleared.</p>@endif
    </section>

    <section class="bg-white rounded-lg shadow-sm p-4">
        <h2 class="font-medium mb-2">Attendance this term</h2>
        @if ($summary)
            <p class="text-sm">{{ $summary['present'] }} present · {{ $summary['late'] }} late · {{ $summary['absent'] }} absent · {{ $summary['excused'] }} excused</p>
            @php($missed = $attendance->whereIn('status', ['absent', 'late']))
            @if ($missed->isNotEmpty())<ul class="mt-2 text-sm text-gray-700">@foreach ($missed as $a)<li>{{ $a->date->format('D j M') }}: {{ ucfirst($a->status) }}</li>@endforeach</ul>@endif
        @endif
    </section>

    @if ($practice !== null)
        <section class="bg-white rounded-lg shadow-sm p-4">
            <h2 class="font-medium">Weekly practice</h2>
            <p class="mt-1 text-sm text-gray-600">Short quizzes on each week's lessons. {{ $student->first_name }} signs in at <a class="text-indigo-700 underline" href="{{ route('cbt.sit.login') }}">{{ route('cbt.sit.login') }}</a> with admission number <strong>{{ $student->admission_no }}</strong> and practice PIN <strong class="tracking-wider">{{ $practicePin }}</strong>.</p>
            @if ($practice->isNotEmpty())
                <ul class="mt-2 divide-y text-sm">
                    @foreach ($practice as $a)
                        <li class="flex items-center justify-between py-2">
                            <span>{{ $a->test->subject->name }}: {{ \Illuminate\Support\Str::after($a->test->title, 'Practice: ') }}</span>
                            @if ($a->submitted_at)
                                <span @class(['font-semibold', 'text-emerald-700' => $a->percent >= 70, 'text-amber-700' => $a->percent >= 50 && $a->percent < 70, 'text-red-700' => $a->percent < 50])>{{ $a->correct }}/{{ $a->total }}</span>
                            @else
                                <span class="text-gray-500">{{ $a->test->isOpen() ? 'Not done yet' : 'Missed' }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="bg-white rounded-lg shadow-sm p-4">
        <h2 class="font-medium mb-2">Assignments</h2>
        @forelse ($assignments as $a)
            <div class="py-2 border-b last:border-0 text-sm">
                <p><strong>{{ $a->subject->name }}</strong>: {{ $a->title }}</p>
                @if ($a->due_on)<p class="text-xs {{ $a->due_on->isPast() ? 'text-gray-500' : 'text-amber-700' }}">Due {{ $a->due_on->format('D j M') }}</p>@endif
                @if ($a->instructions)<p class="text-gray-700 whitespace-pre-line mt-1">{{ $a->instructions }}</p>@endif
                @if ($a->attachment_path)<a class="underline text-indigo-700" href="{{ route('portal.attachment', $a) }}">{{ $a->attachment_name }}</a>@endif
            </div>
        @empty
            <p class="text-sm text-gray-600">No current assignments.</p>
        @endforelse
    </section>

    @if ($currentSchool->hasModule('study_helper') && ($studySettings = app(\App\Services\Study\StudyHelper::class)->settings())['enabled'])
        <section class="bg-white rounded-lg shadow-sm p-4" id="study-helper">
            <h2 class="font-medium">AI study helper</h2>
            <p class="mt-1 text-sm text-gray-600">An AI tutor {{ $student->first_name }} can ask about school work, using their admission number and practice PIN. It gives hints rather than answers, refuses anything unsuitable for children, never asks for personal details, and alerts the school's safeguarding lead if {{ $student->first_name }} says anything that suggests they may be at risk. It can make mistakes.@if ($studySettings['parents_can_read']) You can read every chat.@endif</p>
            @if (session('status'))<p class="mt-2 rounded-md bg-green-50 p-2 text-sm text-green-800">{{ session('status') }}</p>@endif
            <div class="mt-3 flex flex-wrap items-center gap-3">
                @if (app(\App\Services\Study\StudyConsents::class)->has($student))
                    <span class="text-sm text-emerald-700">On since {{ $student->study_consent_at->format('j M Y') }}</span>
                    <a href="{{ route('portal.study.consent.form', $student) }}" class="text-sm text-indigo-700 underline">Consent form and turning it off</a>
                    @if ($studySettings['parents_can_read'])<a href="{{ route('portal.study.chats', $student) }}" class="text-sm text-indigo-700 underline">Read chats</a>@endif
                @else
                    <a href="{{ route('portal.study.consent.form', $student) }}" class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white">Read the consent form</a>
                    <span class="text-sm text-gray-500">{{ $student->first_name }} cannot use it until a parent agrees.</span>
                @endif
            </div>
        </section>
    @endif
</x-portal>
