<x-page :title="$class->name.' '.$subject->name.': question bank'" width="max-w-5xl">
    <x-slot name="actions">
        <x-button-link :href="route('cbt.index')">All tests</x-button-link>
        @if ($questions->isNotEmpty())<x-button-link :href="route('cbt.create', $pair)">New test</x-button-link>@endif
    </x-slot>
    <x-card title="Add questions" subtitle="Type or paste from Word: number each question, letter the options, and put * after the correct one. Add as many as you like at once.">
        <form method="POST" action="{{ route('cbt.questions.store', $pair) }}" class="space-y-3">@csrf
            <textarea name="text" rows="12" class="block w-full rounded-md border-gray-300 font-mono text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="1. What is the value of 3 × 4?
A. 7
B. 12 *
C. 34
D. 1

2. Which of these is a prime number?
A. 9
B. 15
C. 17 *
D. 21">{{ old('text') }}</textarea>
            @error('text')<ul class="text-sm text-red-700 list-disc ps-5">@foreach ($errors->get('text') as $e)@foreach ((array) $e as $line)<li>{{ $line }}</li>@endforeach @endforeach</ul>@enderror
            <div class="flex flex-wrap items-end gap-3">
                <x-field name="topic" label="Topic (optional)" placeholder="e.g. Fractions" />
                <x-primary-button>Add to bank</x-primary-button>
            </div>
        </form>
    </x-card>
    <x-card :title="$questions->count().' questions'">
        <ol class="divide-y">
            @foreach ($questions as $q)
                <li class="py-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <p class="whitespace-pre-line font-medium">{{ $q->body }}</p>
                        <form method="POST" action="{{ route('cbt.questions.destroy', $q) }}" onsubmit="return confirm('Delete this question?')">@csrf @method('DELETE')<button class="text-xs text-red-700 underline">Delete</button></form>
                    </div>
                    <ul class="mt-1 grid gap-1 sm:grid-cols-2">@foreach ($q->options as $i => $o)<li class="{{ $i === $q->answer ? 'font-semibold text-green-700' : 'text-gray-700' }}">{{ chr(65 + $i) }}. {{ $o }}{{ $i === $q->answer ? ' ✓' : '' }}</li>@endforeach</ul>
                    @if ($q->topic)<p class="mt-1 text-xs text-gray-500">{{ $q->topic }}</p>@endif
                </li>
            @endforeach
        </ol>
    </x-card>
</x-page>
