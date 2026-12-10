<x-page title="{{ $flag->severity === 'urgent' ? 'Urgent: ' : '' }}{{ \App\Models\SafeguardingFlag::CATEGORIES[$flag->category] ?? $flag->category }}" width="max-w-3xl">
    <section @class(['surface p-5', 'border-red-300 bg-red-50' => $flag->severity === 'urgent'])>
        <p class="text-sm"><b>{{ $flag->student->fullName() }}</b> · {{ $flag->student->currentEnrollment?->classArm?->label() ?? 'no class' }} · {{ $flag->created_at->timezone(config('figureedu.timezone'))->format('l j M Y, g:ia') }}</p>
        @if ($flag->detail)
            <p class="mt-2 text-sm"><b>{{ $flag->category === 'reported_answer' ? 'The pupil said:' : 'Detail:' }}</b> {{ $flag->detail }}</p>
        @endif
        @if ($flag->category === 'reported_answer')
            <p class="mt-2 text-sm text-gray-700">The reported reply is marked in the conversation below. Check it, put the pupil right if it was wrong, and tell FigureEdu support if the AI keeps getting this kind of question wrong.</p>
        @endif
        @if ($flag->severity === 'urgent')
            <p class="mt-2 text-sm text-red-900">The student's message was <b>not</b> sent to the AI. They were told to speak to a trusted adult, to call 112 if in danger, and that someone at school would check on them. Speak to the child today, privately, and follow your school's child protection policy. Do not contact the family before deciding whether that is safe.</p>
        @endif
    </section>

    @if ($flag->message?->chat)
        <section class="surface bg-gray-50 p-5">
            <h2 class="mb-3 text-sm font-semibold text-gray-900">The conversation</h2>
            @include('study._messages', ['messages' => $flag->message->chat->messages, 'staff' => true])
        </section>
    @endif

    @if ($flag->status === 'open')
        <form method="POST" action="{{ route('safeguarding.review', $flag) }}" class="surface space-y-3 p-5">@csrf
            <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">What was done</span>
                <textarea name="review_note" rows="4" required class="input w-full" placeholder="e.g. Spoke with the child with the counsellor present on 12 Dec. Referred to … No further action needed because …"></textarea></label>
            <x-input-error :messages="$errors->get('review_note')" />
            <x-primary-button>Mark as followed up</x-primary-button>
        </form>
    @else
        <section class="surface p-5 text-sm"><p class="text-gray-500">Followed up by {{ $flag->reviewer?->name }} on {{ $flag->reviewed_at->format('j M Y') }}</p><p class="mt-1 whitespace-pre-line">{{ $flag->review_note }}</p></section>
    @endif
</x-page>
