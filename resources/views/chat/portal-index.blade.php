<x-portal title="Inbox">
    <p class="text-sm text-gray-600">News from the school, your child's class, and your private conversation with the school. Free to use — no airtime needed.</p>
    <ul class="divide-y divide-gray-100 overflow-hidden rounded-xl bg-white shadow-sm">
        @foreach ($threads as $t)
            @php $last = $t->posts()->whereNull('hidden_at')->latest('id')->first(); @endphp
            <li>
                <a href="{{ route('portal.inbox.show', $t) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white" style="background: var(--brand, #4f46e5)">
                        {{ $t->isDirect() ? '✉' : ($t->kind === 'general' ? '📣' : '#') }}
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center justify-between gap-2">
                            <span class="truncate font-medium">{{ $t->title(true) }}</span>
                            @if ($last)<span class="shrink-0 text-[11px] text-gray-500">{{ $last->created_at->timezone(config('figureedu.timezone'))->diffForHumans(short: true) }}</span>@endif
                        </span>
                        <span class="block truncate text-sm text-gray-600">{{ $last ? \Illuminate\Support\Str::limit($last->body, 70) : ($t->isDirect() ? 'Write to the school privately.' : 'No posts yet.') }}</span>
                    </span>
                    @if (($unread[$t->id] ?? 0) > 0)<span class="rounded-full bg-rose-500 px-2 text-xs font-semibold text-white">{{ $unread[$t->id] }}</span>@endif
                </a>
            </li>
        @endforeach
    </ul>
</x-portal>
