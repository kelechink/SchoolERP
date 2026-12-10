@php
    $isPlatform = app(\App\Support\Tenancy\CurrentSchool::class)->isPlatform();
    $navPosition = $isPlatform ? 'left' : ($currentSchool?->setting('nav_position') ?? 'left');
    $nav = \App\Support\NavLinks::for(auth()->user(), $currentSchool);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ $currentSchool?->name ?? config('app.name') }}</title>
        <style>{!! \App\Support\Brand::css($currentSchool?->primary_colour, $currentSchool?->secondary_colour) !!}</style>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="font-sans antialiased">
        @if ($supportVisit = request()->attributes->get('support_visit'))
            <div class="sticky top-0 z-50 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-amber-500 px-4 py-2 text-sm font-medium text-amber-950" role="status">
                <span>Support visit as {{ $supportVisit->asUser?->name }}: read-only, ends {{ $supportVisit->expires_at->timezone('Africa/Lagos')->format('g:i a') }}. Reason: {{ \Illuminate\Support\Str::limit($supportVisit->reason, 80) }}</span>
                <form method="POST" action="{{ route('support-access.end') }}">@csrf<button class="rounded bg-amber-950 px-3 py-1 text-xs font-semibold text-white hover:bg-black">End visit</button></form>
            </div>
        @endif
        <div class="min-h-screen bg-gray-50">
            @if ($navPosition === 'top')
                @include('layouts.navigation', ['nav' => $nav, 'isPlatform' => $isPlatform])
                @isset($header)
                    <header class="border-b border-gray-200/80 bg-white"><div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">{{ $header }}</div></header>
                @endisset
                <main>{{ $slot }}</main>
            @else
                @include('layouts.sidebar', ['nav' => $nav, 'isPlatform' => $isPlatform, 'side' => $navPosition])
                <div class="{{ $navPosition === 'right' ? 'lg:pe-64' : 'lg:ps-64' }}">
                    @isset($header)
                        <header class="sticky top-14 z-20 border-b border-gray-200/80 bg-white/85 backdrop-blur-md supports-[backdrop-filter]:bg-white/70 lg:top-0"><div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">{{ $header }}</div></header>
                    @endisset
                    <main>{{ $slot }}</main>
                </div>
            @endif
        </div>
        @auth @include('layouts._command', ['nav' => $nav, 'isPlatform' => $isPlatform]) @endauth
        @include('layouts._tours')
        @stack('scripts')
        @livewireScripts
    </body>
</html>
