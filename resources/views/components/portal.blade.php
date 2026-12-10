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
<body class="font-sans antialiased bg-gray-100 text-gray-900">
    <header class="text-white" style="background: var(--brand, #1f2937)">
        <div class="max-w-xl mx-auto px-4 py-3 flex items-center justify-between gap-3">
            <a href="{{ route('portal.home') }}" class="flex items-center gap-2 font-semibold">
                @if ($currentSchool->logo_path)<img src="{{ route('school.logo') }}" alt="" class="h-8 w-8 rounded bg-white object-contain">@endif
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
                @if ($inboxUnread !== null)
                    <a href="{{ route('portal.inbox') }}" class="relative text-sm font-medium" data-tour="inbox">Inbox
                        @if ($inboxUnread > 0)<span class="absolute -right-3 -top-2 rounded-full bg-rose-500 px-1.5 text-[10px] font-semibold">{{ $inboxUnread }}</span>@endif
                    </a>
                @endif
                @include('layouts._help-menu', ['light' => true])<form method="POST" action="{{ route('logout') }}">@csrf<button class="text-sm underline">Sign out</button></form></div>
        </div>
    </header>
    <main class="max-w-xl mx-auto px-4 py-5 space-y-4">
        <h1 class="text-lg font-semibold">{{ $title }}</h1>
        <x-flash />
        {{ $slot }}
    </main>
    @if ($currentSchool->hasModule('ai_assistant') && ! request()->routeIs('portal.chat'))
        <a href="{{ route('portal.chat') }}" data-tour="chat-bubble" class="fixed bottom-4 right-4 rounded-full px-4 py-3 text-sm font-medium text-white shadow-lg" style="background: var(--brand, #4f46e5)">Chat with the school</a>
    @endif
    @include('layouts._tours')
    @stack('scripts')
    @livewireScripts
</body>
</html>
