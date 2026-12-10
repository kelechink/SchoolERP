<nav class="flex flex-wrap gap-2 text-sm" aria-label="Assistant">
    @foreach (['assistant.inbox' => 'Inbox', 'assistant.knowledge' => 'Knowledge base', 'assistant.settings' => 'Settings'] as $route => $label)
        @if ($route === 'assistant.inbox' || auth()->user()->can('assistant.manage'))
            <a href="{{ route($route) }}" class="rounded-md px-3 py-1.5 {{ request()->routeIs($route.'*') ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm' }}">{{ $label }}</a>
        @endif
    @endforeach
</nav>
