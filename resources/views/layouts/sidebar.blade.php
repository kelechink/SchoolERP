@php
    $homeUrl = $nav['main'][0][1] ?? url('/');
    $isActive = fn ($pattern) => request()->routeIs($pattern);
    $right = $side === 'right';
@endphp
<div x-data="{ open: false }" @keydown.escape="open = false">
    {{-- Phones and tablets: a slim bar with the menu button. --}}
    <div class="sticky top-0 z-30 flex h-14 items-center justify-between border-b border-gray-200 bg-white px-4 lg:hidden">
        <button type="button" @click="open = true" class="rounded-md p-2 text-gray-600 hover:bg-gray-100 {{ $right ? 'order-last' : '' }}" aria-label="Open menu">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
        </button>
        <a href="{{ $homeUrl }}" class="flex items-center gap-2 font-semibold text-gray-800">
            @include('layouts._school-mark', ['size' => 'h-8 w-8', 'onDark' => false])
            <span class="truncate">{{ $isPlatform ? 'FigureEdu admin' : $currentSchool?->name }}</span>
        </a>
        <div class="flex items-center gap-1">
            <button type="button" @click="$dispatch('open-command')" class="rounded-md p-2 text-gray-600 hover:bg-gray-100" aria-label="Search">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
            </button>
            @unless ($isPlatform)
                @include('layouts._help-menu')
            @endunless
        </div>
    </div>

    <div x-show="open" x-cloak class="fixed inset-0 z-40 bg-gray-900/40 lg:hidden" @click="open = false"></div>

    <aside data-tour="main-nav"
        class="fixed inset-y-0 z-50 flex w-64 flex-col bg-indigo-900 text-indigo-50 transition-transform lg:translate-x-0 {{ $right ? 'right-0' : 'left-0' }}"
        :class="open ? 'translate-x-0' : '{{ $right ? 'translate-x-full' : '-translate-x-full' }}'">
        <a href="{{ $homeUrl }}" class="flex items-center gap-3 border-b border-white/10 px-4 py-4">
            @include('layouts._school-mark', ['size' => 'h-10 w-10', 'onDark' => true])
            <span class="text-sm font-semibold leading-tight text-white">{{ $isPlatform ? 'FigureEdu admin' : $currentSchool?->name }}</span>
        </a>
        @include('layouts._campus-switch')

        <div class="px-3 pt-3">
            <button type="button" @click="$dispatch('open-command'); open = false" class="flex w-full items-center gap-2 rounded-lg bg-white/10 px-3 py-2 text-sm text-indigo-100 ring-1 ring-inset ring-white/10 hover:bg-white/15">
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
                <span class="flex-1 text-left">Search</span>
                <span class="rounded bg-white/10 px-1.5 text-[11px] font-medium text-indigo-200">Ctrl K</span>
            </button>
        </div>
        <nav class="flex-1 space-y-0.5 overflow-y-auto px-2 py-3 text-sm" aria-label="Main">
            @foreach ($nav['main'] as $link)
                @php([$label, $url, $pattern, $icon] = $link)
                <a href="{{ $url }}" @class(['group flex items-center gap-3 rounded-lg px-3 py-2 transition-colors',
                    'bg-white/15 font-medium text-white shadow-sm ring-1 ring-inset ring-white/10' => $isActive($pattern),
                    'text-indigo-100/90 hover:bg-white/10 hover:text-white' => ! $isActive($pattern)])
                    @if ($isActive($pattern)) aria-current="page" @endif>
                    @include('layouts._nav-icon', ['icon' => $icon])<span class="flex-1">{{ $label }}</span>
                    @if (($link[4] ?? 0) > 0)<span class="rounded-full bg-rose-500 px-1.5 text-[11px] font-semibold text-white">{{ $link[4] }}</span>@endif
                </a>
            @endforeach
            @if ($nav['more'])
                <p class="px-3 pb-1 pt-4 text-xs font-semibold uppercase tracking-wide text-indigo-300">Administration</p>
                @foreach ($nav['more'] as [$label, $url, $pattern, $icon])
                    <a href="{{ $url }}" @class(['flex items-center gap-3 rounded-md px-3 py-2',
                        'bg-white/15 font-semibold text-white' => $isActive($pattern),
                        'text-indigo-100 hover:bg-white/10 hover:text-white' => ! $isActive($pattern)])>
                        @include('layouts._nav-icon', ['icon' => $icon])<span>{{ $label }}</span>
                    </a>
                @endforeach
            @endif
        </nav>

        <div class="border-t border-white/10 p-3">
            <div class="flex items-center justify-between gap-2">
                <x-dropdown align="{{ $right ? 'right' : 'left' }}" width="48" contentClasses="py-1 bg-white text-gray-800" direction="up">
                    <x-slot name="trigger">
                        <button class="flex min-w-0 items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm text-white hover:bg-white/10">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/20 font-semibold">{{ mb_substr(Auth::user()->name, 0, 1) }}</span>
                            <span class="truncate">{{ Auth::user()->name }}</span>
                        </button>
                    </x-slot>
                    <x-slot name="content">@include('layouts._user-menu', ['isPlatform' => $isPlatform])</x-slot>
                </x-dropdown>
                @unless ($isPlatform)
                    <div class="hidden lg:block">@include('layouts._help-menu', ['light' => true, 'up' => true])</div>
                @endunless
            </div>
        </div>
    </aside>
</div>
