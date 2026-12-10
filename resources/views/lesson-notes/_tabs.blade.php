<nav class="flex flex-wrap gap-2 text-sm" aria-label="Lesson planning">
    @foreach (['schemes.index' => 'Schemes of work (termly)', 'lesson-notes.index' => 'Weekly lesson notes'] as $route => $label)
        <a href="{{ route($route) }}" class="rounded-md px-3 py-1.5 {{ request()->routeIs(Str::before($route, '.').'.*') ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm' }}">{{ $label }}</a>
    @endforeach
</nav>
