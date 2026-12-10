<x-guest-layout>
    <x-slot name="width">{{ $review ? 'sm:max-w-2xl' : 'sm:max-w-md' }}</x-slot>
    <x-slot name="title">Submitted</x-slot>
    <h1 class="text-lg font-semibold">{{ $review ? 'Practice finished' : 'Test submitted' }}</h1>
    <p class="mt-2 text-sm">{{ $attempt->student->fullName() }}, your answers to <strong>{{ $attempt->test->title }}</strong> have been received.</p>
    @if ($attempt->test->show_score)
        <p class="mt-4 text-center text-4xl font-bold text-indigo-700">{{ $attempt->correct }} / {{ $attempt->total }}</p>
        <p class="text-center text-sm text-gray-600">{{ rtrim(rtrim(number_format($attempt->percent, 1), '0'), '.') }}%</p>
    @endif

    @if ($review)
        <h2 class="mt-6 text-sm font-semibold text-gray-900">Go through the answers</h2>
        <ol class="mt-2 space-y-3">
            @foreach ($review as $i => $row)
                @php($q = $row['question'])
                @php($right = $row['given'] === $q->answer)
                <li @class(['rounded-lg border p-4', 'border-emerald-200 bg-emerald-50/50' => $right, 'border-red-200 bg-red-50/50' => ! $right])>
                    <p class="text-sm font-medium">{{ $loop->iteration }}. {{ $q->body }}</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($q->options as $j => $opt)
                            <li @class(['flex gap-2', 'font-semibold text-emerald-800' => $j === $q->answer, 'text-red-700 line-through' => $j === $row['given'] && ! $right])>
                                <span>{{ chr(65 + $j) }}.</span><span>{{ $opt }}</span>
                                @if ($j === $q->answer)<span aria-label="correct answer">✓</span>@elseif ($j === $row['given'])<span class="no-underline">(your answer)</span>@endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($row['given'] === null)<p class="mt-1 text-xs text-gray-600">You did not answer this one.</p>@endif
                    @if ($q->explanation)<p class="mt-2 text-sm text-gray-700"><span class="font-medium">Why:</span> {{ $q->explanation }}</p>@endif
                </li>
            @endforeach
        </ol>
    @endif

    <form method="POST" action="{{ route('cbt.sit.sign-out') }}" class="mt-6">@csrf
        @if ($practice)<input type="hidden" name="back" value="1">@endif
        <x-secondary-button type="submit" class="w-full justify-center">{{ $practice ? 'Back to my practice' : 'Finish' }}</x-secondary-button>
    </form>
</x-guest-layout>
