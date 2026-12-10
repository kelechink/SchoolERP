<x-guest-layout>
    <x-slot name="width">sm:max-w-2xl</x-slot>
    <x-slot name="title">Weekly practice</x-slot>
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-xs font-medium uppercase tracking-wide text-indigo-700">Weekly practice</p>
            <h1 class="text-lg font-semibold">Hi {{ $student->first_name }}</h1>
            <p class="text-sm text-gray-600">Short quizzes on what you were taught this week. They don't count towards your results, so try your best and learn from the answers.</p>
        </div>
        <div class="flex shrink-0 gap-3 text-sm">
            @if ($currentSchool->hasModule('study_helper') && app(\App\Services\Study\StudyHelper::class)->settings()['enabled'])<a href="{{ route('cbt.sit.study') }}" class="font-medium text-indigo-700 hover:underline">Ask the study helper</a>@endif
            <form method="POST" action="{{ route('cbt.sit.sign-out') }}">@csrf<button class="text-gray-600 hover:underline">Sign out</button></form>
        </div>
    </div>

    <dl class="mt-5 grid grid-cols-3 gap-3 text-center">
        <div class="rounded-lg bg-indigo-50 p-3"><dt class="text-xs text-indigo-900">To do</dt><dd class="text-2xl font-semibold text-indigo-900">{{ $tests->filter(fn ($t) => $t->isOpen() && ! $attempts->get($t->id)?->submitted_at)->count() }}</dd></div>
        <div class="rounded-lg bg-emerald-50 p-3"><dt class="text-xs text-emerald-900">Average</dt><dd class="text-2xl font-semibold text-emerald-900">{{ $average === null ? '—' : $average.'%' }}</dd></div>
        <div class="rounded-lg bg-amber-50 p-3"><dt class="text-xs text-amber-900">Week streak</dt><dd class="text-2xl font-semibold text-amber-900">{{ $streak }}</dd></div>
    </dl>

    @if (session('error'))<p class="mt-4 rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>@endif

    <ul class="mt-5 divide-y divide-gray-100 rounded-lg border border-gray-200">
        @forelse ($tests as $test)
            @php($a = $attempts->get($test->id))
            <li class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div class="min-w-0">
                    <p class="font-medium">{{ $test->subject->name }}: {{ \Illuminate\Support\Str::after($test->title, 'Practice: ') }}</p>
                    <p class="text-xs text-gray-500">Week of {{ $test->week_starting?->format('j M') }} · {{ count($test->question_ids) }} questions · {{ $test->duration_minutes }} min
                        @if ($test->isOpen() && ! $a?->submitted_at) · closes {{ $test->closes_at->timezone(config('figureedu.timezone'))->format('D j M') }}@endif</p>
                </div>
                @if ($a?->submitted_at)
                    <form method="POST" action="{{ route('cbt.sit.practice.open', $a) }}" class="flex items-center gap-3">@csrf
                        <span @class(['rounded-full px-2.5 py-0.5 text-sm font-semibold', 'bg-emerald-100 text-emerald-800' => $a->percent >= 70, 'bg-amber-100 text-amber-800' => $a->percent >= 50 && $a->percent < 70, 'bg-red-100 text-red-800' => $a->percent < 50])>{{ $a->correct }}/{{ $a->total }}</span>
                        <button class="text-sm text-indigo-700 hover:underline">Review</button>
                    </form>
                @elseif ($a && $test->isOpen())
                    <form method="POST" action="{{ route('cbt.sit.practice.open', $a) }}">@csrf<x-primary-button>{{ $a->started_at ? 'Continue' : 'Start' }}</x-primary-button></form>
                @else
                    <span class="text-sm text-gray-500">Closed</span>
                @endif
            </li>
        @empty
            <li class="p-6 text-center text-sm text-gray-500">No practice quizzes yet. They appear at the end of each school week.</li>
        @endforelse
    </ul>
</x-guest-layout>
