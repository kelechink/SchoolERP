@php $initial = $posts->map(fn ($p) => \App\Http\Controllers\ChatController::presentPost($p, auth()->id(), true))->values(); @endphp
<x-portal :title="$thread->title(true)">
    <a href="{{ route('portal.inbox') }}" class="text-sm text-indigo-700">&larr; Inbox</a>
    <section class="flex flex-col overflow-hidden rounded-xl bg-white shadow-sm"
        x-data="chatThread(@js(['posts' => $initial, 'poll' => route('portal.inbox.poll', $thread), 'store' => route('portal.inbox.store', $thread)]))" x-init="start()">
        <div class="space-y-3 overflow-y-auto bg-gray-50 p-3" x-ref="list" style="max-height: 62vh; min-height: 40vh">
            <p x-show="!posts.length" class="py-10 text-center text-sm text-gray-500">{{ $thread->isDirect() ? 'Write to the school. A member of staff will reply here.' : 'Nothing posted yet.' }}</p>
            <template x-for="p in posts" :key="p.id">
                <div class="flex" :class="p.mine ? 'justify-end' : 'justify-start'">
                    <div class="max-w-[85%] rounded-2xl px-3.5 py-2 text-sm shadow-sm" :class="p.mine ? 'text-white rounded-br-sm' : 'bg-white ring-1 ring-gray-200 rounded-bl-sm'" :style="p.mine ? 'background: var(--brand, #4f46e5)' : ''">
                        <span class="block text-[11px] font-semibold opacity-80" x-show="!p.mine" x-text="p.name"></span>
                        <span class="whitespace-pre-line" x-text="p.body"></span>
                        <span class="mt-0.5 block text-right text-[10px] opacity-70" x-text="p.time"></span>
                    </div>
                </div>
            </template>
        </div>
        @if ($canPost)
            <form class="flex items-end gap-2 border-t border-gray-100 p-3" @submit.prevent="send">
                <label for="chat-body" class="sr-only">Message</label>
                <textarea id="chat-body" x-model="body" rows="2" maxlength="2000" placeholder="Type a message" class="flex-1 resize-none rounded-lg border-gray-300 text-sm"></textarea>
                <x-primary-button x-bind:disabled="sending || !body.trim()">Send</x-primary-button>
            </form>
            <p class="px-3 pb-2 text-xs text-red-700" x-show="error" x-text="error"></p>
        @else
            <p class="border-t border-gray-100 p-3 text-xs text-gray-500">Only the school posts here. To ask something, use <a class="text-indigo-700 underline" href="{{ route('portal.inbox') }}">Message the school</a>.</p>
        @endif
    </section>
    @push('scripts')@include('chat._script')@endpush
</x-portal>
