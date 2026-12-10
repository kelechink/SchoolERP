<x-page :title="$note->topic" width="max-w-3xl">
    <x-card>
        <p class="text-sm text-gray-600">{{ $note->staff->fullName() }} · {{ $note->schoolClass->name }} · {{ $note->subject->name }} · week of {{ $note->week_starting->format('j M Y') }}</p>
        @if ($planned)<p class="mt-2 rounded bg-gray-50 p-2 text-sm">Scheme of work, week {{ $note->week_no }}: <span class="font-medium">{{ $planned->topic }}</span></p>@endif
        @if ($note->objectives)<h3 class="font-medium mt-3">Objectives</h3><p class="whitespace-pre-line text-sm">{{ $note->objectives }}</p>@endif
        <h3 class="font-medium mt-3">Lesson plan</h3><p class="whitespace-pre-line text-sm">{{ $note->content }}</p>
        @if ($note->review_note)<p class="mt-3 rounded bg-amber-50 p-2 text-sm">Review: {{ $note->review_note }} — {{ $note->reviewer?->name }}</p>@endif
    </x-card>
    @if ($canReview)
        <x-card title="Review">
            <form method="POST" action="{{ route('lesson-notes.review', $note) }}" class="space-y-3">
                @csrf
                <x-field name="review_note" label="Comment (needed when returning)" type="textarea" />
                <div class="flex gap-2">
                    <button name="status" value="approved" class="px-4 py-2 rounded bg-green-600 text-white text-sm">Approve</button>
                    <button name="status" value="returned" class="px-4 py-2 rounded bg-amber-600 text-white text-sm">Return for changes</button>
                </div>
            </form>
        </x-card>
    @endif
    @if ($note->status === 'returned' && $note->staff->user_id === auth()->id())
        <x-card title="Correct and resubmit">
            <form method="POST" action="{{ route('lesson-notes.update', $note) }}" class="space-y-3">
                @csrf @method('PUT')
                <x-field name="topic" label="Topic" :value="$note->topic" required />
                <x-field name="objectives" label="Objectives" type="textarea" :value="$note->objectives" />
                <x-field name="content" label="Lesson plan" type="textarea" :value="$note->content" required />
                <x-primary-button>Resubmit</x-primary-button>
            </form>
        </x-card>
    @endif
</x-page>
