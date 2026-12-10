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
    @php
        $isPlatformHost = app(\App\Support\Tenancy\CurrentSchool::class)->isPlatform();
        $brandName = $currentSchool?->name ?? ($isPlatformHost ? 'FigureEdu back office' : config('app.name'));
        $split = request()->routeIs('login', 'password.request', 'password.reset', 'password.confirm', 'register');
    @endphp
    <body class="font-sans text-gray-900 antialiased">
        @if ($split)
            <div class="grid min-h-screen lg:grid-cols-2">
                <div class="flex flex-col px-6 py-8 sm:px-12">
                    <a href="/" class="flex items-center gap-3">
                        @include('layouts._school-mark', ['size' => 'h-10 w-10', 'onDark' => false])
                        <span class="font-semibold text-gray-900">{{ $brandName }}</span>
                    </a>
                    <div class="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-12">
                        <h1 class="text-2xl font-semibold tracking-tight text-gray-900">{{ request()->routeIs('login') ? 'Welcome back' : (request()->routeIs('register') ? 'Create your account' : 'Reset your password') }}</h1>
                        <p class="mt-1.5 text-sm text-gray-500">{{ request()->routeIs('login') ? 'Sign in to '.$brandName.'.' : 'We\'ll get you back in quickly.' }}</p>
                        <div class="mt-8">{{ $slot }}</div>
                    </div>
                    <p class="text-xs text-gray-400">Powered by FigureEdu · Your data stays with your school.</p>
                </div>
                <div class="relative hidden overflow-hidden lg:block" style="background: radial-gradient(1200px 600px at 100% 0%, rgb(var(--brand-500, 99 102 241)) 0%, transparent 60%), linear-gradient(160deg, rgb(var(--brand-800, 55 48 163)), rgb(var(--brand-950, 30 27 75)))">
                    <div class="absolute inset-0 opacity-[0.07]" style="background-image: linear-gradient(#fff 1px, transparent 1px), linear-gradient(90deg, #fff 1px, transparent 1px); background-size: 44px 44px"></div>
                    <div class="relative flex h-full flex-col justify-between p-12 text-white">
                        <p class="text-sm font-medium text-white/70">{{ $isPlatformHost ? 'FigureEdu' : 'School management, made simple' }}</p>
                        <div>
                            <p class="max-w-md text-3xl font-semibold leading-tight tracking-tight">Fees, results, attendance and parents — all in one place.</p>
                            <ul class="mt-8 space-y-3 text-sm text-white/80">
                                <li class="flex items-center gap-3"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-white/15 text-xs">✓</span>Online fee payments reconciled automatically</li>
                                <li class="flex items-center gap-3"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-white/15 text-xs">✓</span>Report cards, CBT and weekly AI practice quizzes</li>
                                <li class="flex items-center gap-3"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-white/15 text-xs">✓</span>A parent app with chat, results and the school bus</li>
                            </ul>
                        </div>
                        <div class="grid max-w-md grid-cols-3 gap-3 text-sm">
                            <div class="rounded-xl bg-white/10 p-3 ring-1 ring-inset ring-white/15"><p class="text-xl font-semibold">24/7</p><p class="text-white/70">Parent access</p></div>
                            <div class="rounded-xl bg-white/10 p-3 ring-1 ring-inset ring-white/15"><p class="text-xl font-semibold">₦0</p><p class="text-white/70">In-app chat</p></div>
                            <div class="rounded-xl bg-white/10 p-3 ring-1 ring-inset ring-white/15"><p class="text-xl font-semibold">1 tap</p><p class="text-white/70">Report cards</p></div>
                        </div>
                    </div>
                </div>
            </div>
        @else
            <div class="flex min-h-screen flex-col items-center bg-gray-50 pt-8 sm:justify-center sm:pt-0">
                <a href="/" class="inline-flex items-center gap-3">
                    @include('layouts._school-mark', ['size' => 'h-10 w-10', 'onDark' => false])
                    <span class="text-lg font-semibold text-gray-900">{{ $brandName }}</span>
                </a>
                <div class="surface mb-6 mt-6 w-full {{ $width ?? 'sm:max-w-md' }} overflow-hidden px-6 py-6 sm:px-8">
                    {{ $slot }}
                </div>
            </div>
        @endif
        @stack('scripts')
        @livewireScripts
    </body>
</html>
