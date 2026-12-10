<x-page title="Study chat: {{ $chat->student->fullName() }}" width="max-w-3xl">
    <p class="text-sm text-gray-600"><a href="{{ route('safeguarding.index') }}" class="text-indigo-700 hover:underline">← Safeguarding</a> · started {{ $chat->created_at->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}. Opening this chat is recorded in the audit log.</p>
    <section class="surface bg-gray-50 p-5">@include('study._messages', ['messages' => $chat->messages, 'staff' => true])</section>
</x-page>
