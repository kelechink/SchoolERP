<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ $currentSchool?->name ?? config('app.name') }}</title>
        @if ($currentSchool)
            <style>{!! \App\Support\Brand::css($currentSchool->primary_colour, $currentSchool->secondary_colour) !!}</style>
        @endif

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-gray-100">
            <div class="text-center">
                <a href="/" class="inline-flex flex-col items-center gap-2">
                    <x-application-logo class="w-16 h-16 fill-current text-gray-500" style="color: var(--brand, #6b7280)" />
                    <span class="text-lg font-semibold text-gray-800">
                        {{ $currentSchool?->name ?? (app(\App\Support\Tenancy\CurrentSchool::class)->isPlatform() ? 'FigureEdu back office' : config('app.name')) }}
                    </span>
                </a>
            </div>

            <div class="w-full {{ $width ?? 'sm:max-w-md' }} mt-6 mb-6 px-6 py-4 bg-white shadow-md overflow-hidden sm:rounded-lg">
                {{ $slot }}
            </div>
        </div>
        @stack('scripts')
        @livewireScripts
    </body>
</html>
