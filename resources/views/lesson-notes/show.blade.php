<x-page :title="$note->topic" width="max-w-3xl">
    <x-card>
        <p class="text-sm text-gray-600">{{ $note->staff->fullName() }} · {{ $note->schoolClass->name }} · {{ $note->subject->name }} · week of {{ $note->week_starting->format('j M Y') }}</p>
        @if ($planned)<p class="mt-2 rounded bg-gray-50 p-2 text-sm">Scheme of work, week {{ $note->week_no }}: <span class="font-medium">{{ $planned->topic }}</span></p>@endif
        @if ($note->objectives)<h3 class="font-medium mt-3">Objectives</h3><p class="whitespace-pre-line text-sm">{{ $note->objectives }}</p>@endif
        <h3 class="font-medium mt-3">Lesson plan</h3><p class="whitespace-pre-line text-sm">{{ $note->content }}</p>
        @if ($note->review_note)<p class="mt-3 rounded bg-amber-50 p-2 text-sm">Review: {{ $note->review_note }} — {{ $note->reviewer?->name }}</p>@endif
    </x-card>
    @if ($note->status === 'approved' && $currentSchool->hasModule('cbt'))
        @php($practiceQuiz = \App\Models\CbtTest::practice()->where('lesson_note_id', $note->id)->first())
        <x-card title="Weekly practice" subtitle="Students practise this week's lesson with a short quiz the AI drafts from this note.">
            @if ($practiceQuiz)
                <a href="{{ route('cbt.show', $practiceQuiz) }}" class="text-sm text-indigo-700 hover:underline">{{ $practiceQuiz->status === 'draft' ? 'Review the drafted practice quiz' : 'See practice results' }} →</a>
            @elseif (app(\App\Services\Cbt\CbtEngine::class)->pairs(auth()->user())->has($note->school_class_id.'|'.$note->subject_id))
                <form method="POST" action="{{ route('cbt.practice.from-note', $note) }}" x-data="{ busy: false }" @submit="busy = true">@csrf
                    <x-secondary-button type="submit" x-bind:disabled="busy"><span x-text="busy ? 'Drafting… (up to a minute)' : 'Draft practice quiz now'">Draft practice quiz now</span></x-secondary-button>
                </form>
                <p class="mt-1 text-xs text-gray-500">Otherwise it is drafted automatically on Friday afternoon.</p>
            @else
                <p class="text-sm text-gray-500">The subject teacher reviews the practice quiz drafted on Friday.</p>
            @endif
        </x-card>
    @endif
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
