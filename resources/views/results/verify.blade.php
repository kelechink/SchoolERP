<x-guest-layout>
    <div class="space-y-3 text-center">
        <h1 class="text-lg font-semibold">Result verification</h1>
        @if ($summary)
            <p class="rounded-md bg-green-50 p-3 text-green-800" role="status">This result is genuine.</p>
            <dl class="text-sm text-left grid grid-cols-2 gap-1">
                <dt class="text-gray-500">School</dt><dd>{{ $currentSchool->name }}</dd>
                <dt class="text-gray-500">Student</dt><dd>{{ $summary->student->fullName() }}</dd>
                <dt class="text-gray-500">Class</dt><dd>{{ $summary->classArm->label() }}</dd>
                <dt class="text-gray-500">Term</dt><dd>{{ $summary->term->label() }}</dd>
                <dt class="text-gray-500">Average</dt><dd>{{ number_format($summary->average, 2) }}</dd>
            </dl>
        @else
            <p class="rounded-md bg-red-50 p-3 text-red-800" role="alert">We could not find a published result with this code.</p>
        @endif
    </div>
</x-guest-layout>
