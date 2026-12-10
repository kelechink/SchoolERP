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
        <div class="min-h-screen bg-gray-100">
            @if ($navPosition === 'top')
                @include('layouts.navigation', ['nav' => $nav, 'isPlatform' => $isPlatform])
                @isset($header)
                    <header class="bg-white shadow"><div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">{{ $header }}</div></header>
                @endisset
                <main>{{ $slot }}</main>
            @else
                @include('layouts.sidebar', ['nav' => $nav, 'isPlatform' => $isPlatform, 'side' => $navPosition])
                <div class="{{ $navPosition === 'right' ? 'lg:pe-64' : 'lg:ps-64' }}">
                    @isset($header)
                        <header class="bg-white shadow"><div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">{{ $header }}</div></header>
                    @endisset
                    <main>{{ $slot }}</main>
                </div>
            @endif
        </div>
        @include('layouts._tours')
        @stack('scripts')
        @livewireScripts
    </body>
</html>
