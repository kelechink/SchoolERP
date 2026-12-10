<x-portal title="{{ $student->first_name }}'s study chats">
    <a href="{{ route('portal.child', $student) }}" class="text-sm text-indigo-700 hover:underline">← {{ $student->first_name }}</a>
    <p class="mt-2 text-sm text-gray-600">Everything {{ $student->first_name }} has asked the AI study helper, and its answers. The school can read these too.</p>
    <div class="mt-4 space-y-5">
        @forelse ($chats as $chat)
            <section class="rounded-xl bg-gray-50 p-4 ring-1 ring-gray-200">
                <p class="mb-3 text-xs text-gray-500">{{ $chat->last_message_at?->timezone(config('figureedu.timezone'))->format('l j M, g:ia') }}</p>
                @include('study._messages', ['messages' => $chat->messages])
            </section>
        @empty
            <p class="text-sm text-gray-500">No chats yet.</p>
        @endforelse
    </div>
</x-portal>
