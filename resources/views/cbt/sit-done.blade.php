<x-guest-layout>
    <x-slot name="title">Submitted</x-slot>
    <h1 class="text-lg font-semibold">Test submitted</h1>
    <p class="mt-2 text-sm">{{ $attempt->student->fullName() }}, your answers to <strong>{{ $attempt->test->title }}</strong> have been received.</p>
    @if ($attempt->test->show_score)
        <p class="mt-4 text-center text-4xl font-bold text-indigo-700">{{ $attempt->correct }} / {{ $attempt->total }}</p>
        <p class="text-center text-sm text-gray-600">{{ rtrim(rtrim(number_format($attempt->percent, 1), '0'), '.') }}%</p>
    @endif
    <form method="POST" action="{{ route('cbt.sit.sign-out') }}" class="mt-6">@csrf<x-secondary-button type="submit" class="w-full justify-center">Finish</x-secondary-button></form>
</x-guest-layout>
