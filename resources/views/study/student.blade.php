<x-guest-layout>
    <x-slot name="width">sm:max-w-3xl</x-slot>
    <x-slot name="title">Study helper</x-slot>
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-xs font-medium uppercase tracking-wide text-indigo-700">AI study helper</p>
            <h1 class="text-lg font-semibold">Hi {{ $student->first_name }}, what are you learning?</h1>
            <p class="text-sm text-gray-600">Ask about any topic from class. It gives hints first, so you do the thinking.</p>
        </div>
        <div class="flex shrink-0 items-center gap-3 text-sm">
            <form method="POST" action="{{ route('cbt.sit.study.language') }}">@csrf
                <label class="sr-only" for="language">Language</label>
                <select id="language" name="language" class="rounded-md border-gray-300 py-1 text-sm" data-autosubmit>
                    @foreach (\App\Services\Study\StudyHelper::LANGUAGES as $code => $name)<option value="{{ $code }}" @selected($language === $code)>{{ $name }}</option>@endforeach
                </select>
            </form>
            <a href="{{ route('cbt.sit.practice') }}" class="text-indigo-700 hover:underline">Practice</a>
            <form method="POST" action="{{ route('cbt.sit.sign-out') }}">@csrf<button class="text-gray-600 hover:underline">Sign out</button></form>
        </div>
    </div>

    <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">
        This helper is an AI. It can make mistakes, so check with your teacher. <b>Your teachers and parents can read these chats.</b>
        Never share your phone number, address or passwords. If something is worrying you, talk to a teacher or a grown-up you trust.
    </p>

    @if (session('status'))<p class="mt-4 rounded-md bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</p>@endif
    @if (session('error'))<p class="mt-4 rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>@endif

    <div class="mt-5 grid gap-4 sm:grid-cols-[11rem,1fr]">
        <nav class="space-y-1 text-sm" aria-label="Your chats">
            <a href="{{ route('cbt.sit.study') }}" @class(['block rounded-md px-3 py-2 font-medium', 'bg-indigo-50 text-indigo-800' => ! $chat, 'text-gray-700 hover:bg-gray-50' => $chat])>+ New question</a>
            @foreach ($chats as $c)
                <a href="{{ route('cbt.sit.study.chat', $c->ulid) }}" @class(['block truncate rounded-md px-3 py-2', 'bg-indigo-50 text-indigo-800' => $chat?->id === $c->id, 'text-gray-600 hover:bg-gray-50' => $chat?->id !== $c->id])>{{ $c->title ?: 'Chat' }}</a>
            @endforeach
        </nav>

        <section class="flex min-h-[24rem] flex-col rounded-xl bg-gray-50 p-4 ring-1 ring-gray-200">
            <div class="flex-1">
                @if ($chat)
                    @include('study._messages', ['messages' => $chat->messages, 'reportTo' => route('cbt.sit.study.report', $chat->ulid)])
                @else
                    <div class="grid h-full place-items-center text-center text-sm text-gray-500">
                        <div>
                            <p class="font-medium text-gray-700">Try asking</p>
                            <p class="mt-2">"Explain photosynthesis simply"</p>
                            <p>"Give me 3 practice questions on fractions"</p>
                            <p>"How do I start a composition about my holiday?"</p>
                        </div>
                    </div>
                @endif
            </div>
            @if ($unavailable)
                <p class="mt-4 rounded-md bg-white p-3 text-center text-sm text-gray-600 ring-1 ring-gray-200">{{ $unavailable }}</p>
            @else
                <form method="POST" action="{{ $chat ? route('cbt.sit.study.reply', $chat->ulid) : route('cbt.sit.study.ask') }}" class="mt-4 flex gap-2" x-data="{ busy: false }" @submit="busy = true" data-offline-draft="study-{{ $student->ulid }}">
                    @csrf
                    <label for="message" class="sr-only">Your question</label>
                    <textarea id="message" name="message" rows="2" maxlength="600" required class="input flex-1 resize-none" placeholder="Type your question…"></textarea>
                    <button class="btn btn-primary self-end" :disabled="busy" x-text="busy ? 'Thinking…' : 'Ask'">Ask</button>
                </form>
                <p class="mt-2 rounded-md bg-amber-50 p-2 text-sm text-amber-900" data-offline-note hidden></p>
                <p class="mt-1 text-right text-xs text-gray-500">{{ $left }} {{ str('question')->plural($left) }} left today</p>
            @endif
        </section>
    </div>
</x-guest-layout>
