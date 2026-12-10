@php($t = $attempt->test)
<x-guest-layout>
    <x-slot name="title">{{ $t->title }}</x-slot>
    <h1 class="text-lg font-semibold">{{ $t->title }}</h1>
    <p class="mt-1 text-sm">{{ $attempt->student->fullName() }} · {{ $attempt->student->admission_no }}</p>
    <ul class="mt-3 list-disc space-y-1 ps-5 text-sm text-gray-700">
        <li>{{ $t->question_count }} questions · {{ $t->duration_minutes + $attempt->extra_minutes }} minutes</li>
        <li>The timer starts when you press Start and keeps running if you close the page.</li>
        <li>Your answers save as you choose them. When time is up, the test is submitted for you.</li>
    </ul>
    @if ($t->instructions)<p class="mt-3 whitespace-pre-line text-sm">{{ $t->instructions }}</p>@endif
    <p class="mt-3 text-sm">Not you? <form method="POST" action="{{ route('cbt.sit.sign-out') }}" class="inline">@csrf<button class="underline">Sign out</button></form></p>
    <form method="POST" action="{{ route('cbt.sit.start') }}" class="mt-4">@csrf<x-primary-button class="w-full justify-center">Start the test</x-primary-button></form>
</x-guest-layout>
