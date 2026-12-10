@php
    $channels = $threads->reject->isDirect();
    $direct = $threads->filter->isDirect();
    $tz = config('figureedu.timezone');
    $initial = $posts->map(fn ($p) => \App\Http\Controllers\ChatController::presentPost($p, auth()->id(), false))->values();
@endphp
<x-page title="Parent chat" width="max-w-7xl">
    <x-slot name="actions">
        <span class="text-xs text-gray-500">In-app messages are free. WhatsApp is used only when you tick it, or to remind a parent who hasn't read a private message.</span>
    </x-slot>
    @if (session('error'))<p class="rounded-md bg-red-50 p-3 text-sm text-red-800">{{ session('error') }}</p>@endif

    <div class="grid overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-200 lg:grid-cols-[18rem_1fr_16rem]" style="min-height: 70vh">
        {{-- Thread list --}}
        <aside class="border-b border-gray-200 lg:border-b-0 lg:border-r">
            <form method="GET" action="{{ $thread ? route('chat.show', $thread) : route('chat.index') }}" class="border-b border-gray-100 p-3">
                <label for="q" class="sr-only">Search families</label>
                <input id="q" name="q" value="{{ request('q') }}" placeholder="Search families" class="w-full rounded-md border-gray-300 text-sm">
            </form>
            <p class="px-4 pt-3 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Channels</p>
            <ul class="max-h-56 overflow-y-auto px-2 py-1">
                @foreach ($channels as $t)
                    <li><a href="{{ route('chat.show', $t) }}" @class(['flex items-center justify-between rounded-md px-3 py-2 text-sm',
                        'bg-indigo-50 font-semibold text-indigo-800' => $thread?->is($t), 'hover:bg-gray-50' => ! $thread?->is($t)])>
                        <span class="truncate"># {{ $t->title(false) }}</span>
                        @if (($unread[$t->id] ?? 0) > 0)<span class="rounded-full bg-indigo-600 px-1.5 text-[11px] font-semibold text-white">{{ $unread[$t->id] }}</span>@endif
                    </a></li>
                @endforeach
            </ul>
            <p class="px-4 pt-3 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Families</p>
            <ul class="max-h-72 overflow-y-auto px-2 py-1">
                @forelse ($direct as $t)
                    <li><a href="{{ route('chat.show', $t) }}" @class(['flex items-center justify-between gap-2 rounded-md px-3 py-2 text-sm',
                        'bg-indigo-50 font-semibold text-indigo-800' => $thread?->is($t), 'hover:bg-gray-50' => ! $thread?->is($t)])>
                        <span class="min-w-0">
                            <span class="block truncate">{{ $t->guardian?->name }}</span>
                            <span class="block text-[11px] font-normal text-gray-500">{{ $t->last_post_at?->timezone($tz)->diffForHumans(short: true) }}</span>
                        </span>
                        @if (($unread[$t->id] ?? 0) > 0)<span class="rounded-full bg-rose-500 px-1.5 text-[11px] font-semibold text-white">{{ $unread[$t->id] }}</span>@endif
                    </a></li>
                @empty
                    <li class="px-3 py-2 text-sm text-gray-500">{{ request('q') ? 'No families match.' : 'No private conversations yet.' }}</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('chat.start') }}" class="border-t border-gray-100 p-3" x-data="guardianPicker()">@csrf
                <label class="text-xs font-medium text-gray-600" for="gp">Message a parent</label>
                <input id="gp" x-model="q" @input.debounce.300ms="search" placeholder="Name or phone" class="mt-1 w-full rounded-md border-gray-300 text-sm" autocomplete="off">
                <input type="hidden" name="guardian" :value="picked">
                <ul class="mt-1 max-h-40 overflow-y-auto text-sm" x-show="results.length" x-cloak>
                    <template x-for="g in results" :key="g.id">
                        <li><button type="submit" @click="picked = g.id" class="w-full rounded px-2 py-1 text-left hover:bg-indigo-50"><span x-text="g.name"></span> <span class="text-xs text-gray-500" x-text="g.phone"></span></button></li>
                    </template>
                </ul>
            </form>
        </aside>

        {{-- Conversation --}}
        <section class="flex min-h-[60vh] flex-col">
            @if ($thread)
                <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3">
                    <div>
                        <h3 class="font-semibold">{{ $thread->isDirect() ? $thread->guardian?->name : '# '.$thread->title(false) }}</h3>
                        <p class="text-xs text-gray-500">
                            @if ($thread->isDirect()) Private — only this family and school staff see it.
                            @elseif ($thread->kind === 'general') Every parent in the school sees this channel.
                            @else Parents of {{ $thread->classArm?->label() ?? 'this class' }} see this channel. @endif
                        </p>
                    </div>
                    @if (! $thread->isDirect() && auth()->user()->can('chat.manage'))
                        <form method="POST" action="{{ route('chat.settings', $thread) }}" class="flex items-center gap-2 text-xs">@csrf @method('PUT')
                            <label class="flex items-center gap-1"><input type="checkbox" name="parents_can_post" value="1" @checked($thread->parents_can_post) onchange="this.form.submit()" class="rounded border-gray-300"> Parents can post</label>
                        </form>
                    @endif
                </header>

                <div class="flex flex-1 flex-col" x-data="chatThread(@js(['posts' => $initial, 'poll' => route('chat.poll', $thread), 'store' => route('chat.store', $thread)]))" x-init="start()">
                    <div class="flex-1 space-y-3 overflow-y-auto bg-gray-50/60 px-5 py-4" x-ref="list" style="max-height: 60vh">
                        <p x-show="!posts.length" class="py-10 text-center text-sm text-gray-500">No messages yet. Say hello.</p>
                        <template x-for="p in posts" :key="p.id">
                            <div class="flex" :class="p.mine ? 'justify-end' : 'justify-start'">
                                <div class="max-w-[80%] rounded-2xl px-3.5 py-2 text-sm shadow-sm" :class="p.mine ? 'bg-indigo-600 text-white rounded-br-sm' : (p.author === 'parent' ? 'bg-white ring-1 ring-gray-200 rounded-bl-sm' : 'bg-amber-50 ring-1 ring-amber-200 rounded-bl-sm')">
                                    <span class="block text-[11px] font-semibold" :class="p.mine ? 'text-indigo-100' : 'text-gray-600'" x-text="p.mine ? 'You' : p.name"></span>
                                    <span class="whitespace-pre-line" x-text="p.body"></span>
                                    <span class="mt-0.5 flex items-center justify-end gap-2 text-[10px] opacity-70">
                                        <span x-text="p.time"></span>
                                        @can('chat.manage')
                                            <form method="POST" :action="'{{ url('chat/posts') }}/' + p.id + '/hide'" onsubmit="return confirm('Remove this message for everyone?')">@csrf<button class="underline">remove</button></form>
                                        @endcan
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>
                    @if ($canPost)
                        <form class="border-t border-gray-100 p-3" @submit.prevent="send">
                            <div class="flex items-end gap-2">
                                <label for="chat-body" class="sr-only">Message</label>
                                <textarea id="chat-body" x-model="body" rows="2" maxlength="2000" @keydown.enter.prevent.exact="send" placeholder="Write a message — Enter to send, Shift+Enter for a new line" class="flex-1 resize-none rounded-lg border-gray-300 text-sm"></textarea>
                                <x-primary-button x-bind:disabled="sending || !body.trim()">Send</x-primary-button>
                            </div>
                            <label class="mt-2 flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" x-model="whatsapp" class="rounded border-gray-300">
                                Also send by WhatsApp/SMS {{ $thread->isDirect() ? 'to this parent' : 'to every parent in this channel' }} (uses message credit)</label>
                            <p class="mt-1 text-xs text-red-700" x-show="error" x-text="error"></p>
                        </form>
                    @else
                        <p class="border-t border-gray-100 p-3 text-xs text-gray-500">Only the proprietor, principal or admin office post in this channel.</p>
                    @endif
                </div>
            @else
                <div class="m-auto max-w-sm p-10 text-center text-sm text-gray-500">
                    <p class="text-base font-semibold text-gray-800">Talk to parents for free</p>
                    <p class="mt-2">Post to everyone, to a class, or message a family privately. Pick a channel or search for a parent on the left.</p>
                </div>
            @endif
        </section>

        {{-- Family details --}}
        <aside class="hidden border-l border-gray-200 p-4 text-sm lg:block">
            @if ($family)
                <p class="font-semibold">{{ $family->name }}</p>
                <p class="text-gray-600"><a href="tel:{{ $family->phone }}" class="text-indigo-700">{{ \App\Support\Phone::local($family->phone) }}</a></p>
                @if ($family->email)<p class="truncate text-gray-600">{{ $family->email }}</p>@endif
                <p class="mt-4 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Children</p>
                <ul class="mt-1 space-y-2">
                    @foreach ($family->students as $child)
                        <li>
                            @can('students.view')<a class="font-medium text-indigo-700" href="{{ route('students.show', $child) }}">{{ $child->fullName() }}</a>@else<span class="font-medium">{{ $child->fullName() }}</span>@endcan
                            <span class="block text-xs text-gray-500">{{ $child->currentEnrollment?->classArm?->label() ?? 'Not enrolled this session' }}</span>
                        </li>
                    @endforeach
                </ul>
                @if (! $family->user_id)
                    <p class="mt-4 rounded-md bg-amber-50 p-2 text-xs text-amber-800">This parent hasn't signed in to the portal yet. Tick "Also send by WhatsApp" so they get your message.</p>
                @endif
            @elseif ($thread)
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">About channels</p>
                <p class="mt-1 text-gray-600">Posts here reach parents in the app at no cost. Use it for reminders, events and class news. Parents get a WhatsApp only if you tick the box.</p>
            @endif
            @can('chat.manage')
                <form method="POST" action="{{ route('chat.nudge-settings') }}" class="mt-6 space-y-2 border-t border-gray-100 pt-4">@csrf @method('PUT')
                    <x-select name="nudge_after_minutes" label="Remind unread parents by WhatsApp after"
                        :options="[0 => 'Never', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 1440 => '1 day']"
                        :value="(string) $currentSchool->setting('chat.nudge_after_minutes')" />
                    <x-secondary-button type="submit">Save</x-secondary-button>
                </form>
            @endcan
        </aside>
    </div>

    @push('scripts')
        @include('chat._script', ['guardianSearch' => route('chat.families')])
    @endpush
</x-page>
