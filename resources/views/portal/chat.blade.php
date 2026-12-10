<x-portal title="Chat with {{ $assistant->enabled ? $assistant->name : 'the school' }}">
    <section class="bg-white rounded-lg shadow-sm p-3 space-y-3" data-tour="chat-thread" id="chat-thread">
        @forelse ($messages as $m)
            <div class="flex {{ $m->role === 'parent' ? 'justify-end' : 'justify-start' }}">
                <div class="max-w-[85%] rounded-lg px-3 py-2 text-sm whitespace-pre-line {{ $m->role === 'parent' ? 'bg-indigo-600 text-white' : ($m->role === 'staff' ? 'bg-amber-50 text-gray-900 ring-1 ring-amber-200' : 'bg-gray-100 text-gray-900') }}">
                    @if ($m->role === 'staff')<span class="block text-xs font-medium text-amber-800">{{ $m->user?->name ?? 'School staff' }}</span>@endif
                    {!! nl2br(preg_replace('~(https?://[^\s<]+)~', '<a href="$1" class="underline">$1</a>', e($m->body)), false) !!}
                    <span class="block mt-1 text-[10px] opacity-70">{{ $m->created_at->setTimezone(config('figureedu.timezone'))->format('j M, g:ia') }}{{ $m->channel === 'whatsapp' ? ' · WhatsApp' : '' }}</span>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-600">Ask about fees, results, attendance or school dates{{ $assistant->enabled ? '' : '. Staff will reply during school hours' }}.</p>
        @endforelse
        @if ($conversation->status === 'staff')
            <p class="text-xs text-amber-800 bg-amber-50 rounded p-2">A member of staff has this conversation and will reply here.</p>
        @endif
    </section>

    @if ($assistant->enabled)
        <div class="flex flex-wrap gap-2" data-tour="quick-replies">
            @foreach ($quickReplies as $q)
                <form method="POST" action="{{ route('portal.chat.send') }}">@csrf<input type="hidden" name="body" value="{{ $q }}">
                    <button class="rounded-full bg-white px-3 py-1 text-xs shadow-sm ring-1 ring-gray-200 hover:ring-indigo-300">{{ $q }}</button></form>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('portal.chat.send') }}" class="flex gap-2">
        @csrf
        <label for="body" class="sr-only">Your message</label>
        <input id="body" name="body" maxlength="1000" required autocomplete="off" placeholder="Type a message" class="flex-1 rounded-md border-gray-300 shadow-sm">
        <x-primary-button>Send</x-primary-button>
    </form>
    <x-input-error :messages="$errors->get('body')" />

    <details class="bg-white rounded-lg shadow-sm p-4 text-sm">
        <summary class="font-medium cursor-pointer">Message a person at the school</summary>
        <form method="POST" action="{{ route('portal.chat.human') }}" class="mt-3 space-y-3">
            @csrf
            <x-select name="category" label="Who should reply" :options="$categories" />
            <x-field name="body" label="Your message" type="textarea" id="human-body" />
            <x-secondary-button type="submit">Send to staff</x-secondary-button>
        </form>
    </details>
    <script nonce="{{ Vite::cspNonce() }}">document.getElementById('chat-thread')?.lastElementChild?.scrollIntoView({block: 'end'});</script>
</x-portal>
