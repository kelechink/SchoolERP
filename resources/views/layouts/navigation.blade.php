@php
    $isPlatform = app(\App\Support\Tenancy\CurrentSchool::class)->isPlatform();
    $links = $isPlatform
        ? [['Schools', route('admin.schools.index'), 'admin.schools.*'], ['Support', route('admin.support.index'), 'admin.support.*'], ['Visits', route('admin.visits.index'), 'admin.visits.*'], ['Billing', route('admin.billing.index'), 'admin.billing.*'], ['Tours', route('admin.tours.index'), 'admin.tours.*'], ['Health', route('admin.health.index'), 'admin.health.*']]
        : array_values(array_filter([
            ['Dashboard', route('dashboard'), 'dashboard'],
            Auth::user()->can('students.view') ? ['Students', route('students.index'), 'students.*'] : null,
            Auth::user()->can('guardians.view') ? ['Parents', route('guardians.index'), 'guardians.*'] : null,
            Auth::user()->can('staff.view') ? ['Staff', route('staff.index'), 'staff.*'] : null,
            Auth::user()->canAny(['attendance.take', 'attendance.manage']) && $currentSchool?->hasModule('attendance') ? ['Attendance', route('attendance.index'), 'attendance.*'] : null,
            Auth::user()->canAny(['results.enter', 'results.review']) ? ['Results', route('results.home'), 'results.*'] : null,
            Auth::user()->can('fees.view') ? ['Fees', route('fees.invoices'), 'fees.*'] : null,
            Auth::user()->canAny(['inventory.view', 'store.pickup']) && $currentSchool?->hasModule('inventory') ? ['Store', Auth::user()->can('inventory.view') ? route('inventory.index') : route('store.pickup'), ['inventory.*', 'store.*']] : null,
            Auth::user()->can('messages.view') && $currentSchool?->hasModule('communication') ? ['Messages', route('messages.index'), 'messages.*'] : null,
        ]));
    // Less frequent pages live in the user menu so the top bar fits.
    $menuLinks = $isPlatform ? [] : array_values(array_filter([
        Auth::user()->can('setup.manage') ? ['School setup', route('setup.index')] : null,
        Auth::user()->can('assistant.inbox') && $currentSchool?->hasModule('ai_assistant') ? ['Parent inbox (AI assistant)', route('assistant.inbox')] : null,
        Auth::user()->can('users.view') ? ['Users', route('users.index')] : null,
        Auth::user()->can('audit.view') ? ['Audit log', route('audit.index')] : null,
        Auth::user()->can('school.settings') ? ['Billing', route('billing.index')] : null,
    ]));
    $homeUrl = $links[0][1];
@endphp
<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ $homeUrl }}" class="flex items-center gap-2">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" style="color: var(--brand, #1f2937)" />
                        <span class="hidden md:inline font-semibold text-gray-800">{{ $isPlatform ? 'FigureEdu admin' : $currentSchool?->name }}</span>
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-4 xl:space-x-6 sm:-my-px sm:ms-6 sm:flex" data-tour="main-nav">
                    @foreach ($links as [$label, $url, $pattern])
                        <x-nav-link :href="$url" :active="request()->routeIs($pattern)">{{ $label }}</x-nav-link>
                    @endforeach
                </div>
            </div>

            <!-- Help and settings -->
            <div class="hidden sm:flex sm:items-center sm:ms-6 gap-3 ps-4">
                @unless ($isPlatform)
                    @include('layouts._help-menu')
                @endunless
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div class="max-w-[9rem] truncate">{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        @unless ($isPlatform)
                            <x-dropdown-link :href="route('profile.edit')">
                                {{ __('Profile') }}
                            </x-dropdown-link>
                            @foreach ($menuLinks as [$label, $url])
                                <x-dropdown-link :href="$url">{{ $label }}</x-dropdown-link>
                            @endforeach
                        @endunless

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            @foreach ($links as [$label, $url, $pattern])
                <x-responsive-nav-link :href="$url" :active="request()->routeIs($pattern)">{{ $label }}</x-responsive-nav-link>
            @endforeach
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                @unless ($isPlatform)
                    <x-responsive-nav-link :href="route('profile.edit')">
                        {{ __('Profile') }}
                    </x-responsive-nav-link>
                    @foreach ($menuLinks as [$label, $url])
                        <x-responsive-nav-link :href="$url">{{ $label }}</x-responsive-nav-link>
                    @endforeach
                @endunless

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
