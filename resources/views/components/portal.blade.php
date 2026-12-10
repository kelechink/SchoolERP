@props(['title'])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · {{ $currentSchool->name }}</title>
    <style>{!! \App\Support\Brand::css($currentSchool->primary_colour, $currentSchool->secondary_colour) !!}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-900 pb-20">
    <header class="sticky top-0 z-30 text-white shadow-sm" style="background: linear-gradient(135deg, rgb(var(--brand-700, 67 56 202)), rgb(var(--brand-900, 49 46 129)))">
        <div class="max-w-xl mx-auto px-4 py-3 flex items-center justify-between gap-3">
            <a href="{{ route('portal.home') }}" class="flex items-center gap-2 font-semibold">
                @include('layouts._school-mark', ['size' => 'h-8 w-8', 'onDark' => true])
                <span>{{ $currentSchool->name }}</span>
            </a>
            @php
                $inboxUnread = null;
                if (auth()->check() && $currentSchool->hasModule('communication') && \Route::has('portal.inbox')) {
                    $pc = app(\App\Services\Messaging\ParentChat::class);
                    $inboxUnread = array_sum($pc->unread(auth()->user(), $pc->parentThreads(auth()->user())));
                }
            @endphp
            <div class="flex items-center gap-3">
                @include('layouts._help-menu', ['light' => true])<form method="POST" action="{{ route('logout') }}">@csrf<button class="text-sm underline">Sign out</button></form></div>
        </div>
    </header>
    <main class="max-w-xl mx-auto px-4 py-5 space-y-4">
        <h1 class="text-xl font-semibold tracking-tight">{{ $title }}</h1>
        <x-flash />
        {{ $slot }}
    </main>
    @auth
        @php
            $tabs = array_values(array_filter([
                ['Home', route('portal.home'), 'portal.home', 'M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z', null],
                $inboxUnread !== null ? ['Inbox', route('portal.inbox'), 'portal.inbox*', 'M22 12h-6l-2 3h-4l-2-3H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z', $inboxUnread] : null,
                $currentSchool->hasModule('ai_assistant') ? ['Ask', route('portal.chat'), 'portal.chat*', 'M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-6.4A8 8 0 1 1 21 12', null] : null,
                $currentSchool->hasModule('inventory') && \Route::has('portal.store') ? ['Store', route('portal.store'), 'portal.store*', 'M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8', null] : null,
            ]));
        @endphp
        <nav class="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/90 backdrop-blur-md" aria-label="Parent app" style="padding-bottom: env(safe-area-inset-bottom)">
            <div class="mx-auto flex max-w-xl">
                @foreach ($tabs as [$label, $url, $pattern, $icon, $badge])
                    @php($on = request()->routeIs($pattern))
                    <a href="{{ $url }}" @class(['relative flex flex-1 flex-col items-center gap-0.5 py-2 text-[11px] font-medium', 'text-indigo-700' => $on, 'text-gray-500' => ! $on])
                        @if ($label === 'Ask') data-tour="chat-bubble" @endif @if ($on) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="{{ $on ? 2.2 : 1.8 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}" /></svg>
                        @if ($label === 'Ask')<span aria-hidden="true">Ask the school</span><span class="sr-only">Chat with the school</span>@else{{ $label }}@endif
                        @if ($badge)<span class="absolute right-1/2 top-1 translate-x-4 rounded-full bg-rose-500 px-1.5 text-[10px] font-semibold text-white">{{ $badge }}</span>@endif
                    </a>
                @endforeach
            </div>
        </nav>
    @endauth
    @include('layouts._tours')
    @stack('scripts')
    @livewireScripts
</body>
</html>
