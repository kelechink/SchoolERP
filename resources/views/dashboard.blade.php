<x-app-layout>
    <x-slot name="title">Dashboard</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $school->name }}</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm rounded-lg p-6">
                <p class="text-gray-900">Welcome, {{ auth()->user()->name }}.</p>
                @if ($roles->isNotEmpty())
                    <p class="mt-1 text-sm text-gray-600">
                        Signed in as
                        {{ $roles->map(fn ($r) => config('figureedu.school_roles.'.$r, $r))->join(', ') }}.
                    </p>
                @endif
                @if ($school->isReadOnly())
                    <p class="mt-4 rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                        This school is in read-only mode until the FigureEdu invoice is paid. Nothing has been deleted.
                    </p>
                @endif
            </div>

            @if (session('status'))
                <p class="rounded-md bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</p>
            @endif

            @if ($staff && $school->hasModule('staff_attendance') && auth()->user()->can('staff_attendance.self'))
                <div class="bg-white shadow-sm rounded-lg p-6 flex flex-wrap items-center justify-between gap-4" data-tour="clock-in">
                    <div>
                        <h3 class="font-medium text-gray-900">Today</h3>
                        <p class="mt-1 text-sm text-gray-600">
                            @if (! $clock?->clock_in)
                                You have not clocked in yet.
                            @elseif (! $clock->clock_out)
                                Clocked in at {{ $clock->clock_in }}{{ $clock->status === 'late' ? ' (late)' : '' }}.
                            @else
                                In {{ $clock->clock_in }}, out {{ $clock->clock_out }}.
                            @endif
                        </p>
                    </div>
                    @unless ($clock?->clock_out)
                        <form method="POST" action="{{ route('staff-attendance.clock') }}">
                            @csrf
                            <x-primary-button>{{ $clock?->clock_in ? 'Clock out' : 'Clock in' }}</x-primary-button>
                        </form>
                    @endunless
                </div>
            @endif

            @if ($checklist && collect($checklist)->contains('done', false))
                @php($done = collect($checklist)->where('done', true)->count())
                <x-card title="Getting started" :subtitle="$done.' of '.count($checklist).' done'" data-tour="getting-started">
                    <div class="h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full bg-green-600" style="width: {{ round($done / count($checklist) * 100) }}%"></div></div>
                    <ul class="mt-4 grid gap-2 sm:grid-cols-2 text-sm">
                        @foreach ($checklist as $step)
                            <li class="flex items-center gap-2">
                                <span aria-hidden="true" @class(['inline-flex h-5 w-5 items-center justify-center rounded-full text-xs', 'bg-green-600 text-white' => $step['done'], 'border border-gray-300' => ! $step['done']])>{{ $step['done'] ? '✓' : '' }}</span>
                                @if (! $step['done'] && $step['url'])
                                    <a href="{{ $step['url'] }}" class="text-indigo-700 hover:underline">{{ $step['label'] }}</a>
                                @else
                                    <span @class(['text-gray-500 line-through' => $step['done']])>{{ $step['label'] }}</span>
                                @endif
                                <span class="sr-only">{{ $step['done'] ? '(done)' : '(to do)' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($stats)
                @include('dashboard._stats')
            @endif

            @if ($work)
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-tour="my-work">
                    @foreach ($work as [$label, $url, $hint])
                        <a href="{{ $url }}" class="block bg-white shadow-sm rounded-lg p-5 hover:ring-2 hover:ring-gray-200">
                            <span class="font-medium text-gray-900">{{ $label }}</span>
                            <span class="mt-1 block text-sm text-gray-600">{{ $hint }}</span>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-medium text-gray-900">Plan</h3>
                <p class="mt-1 text-sm text-gray-600">{{ config('figureedu.plans.'.$school->plan.'.name') }}</p>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach ($school->modules->where('enabled', true) as $module)
                        <li class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700">
                            {{ config('figureedu.modules.'.$module->module.'.name', $module->module) }}
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
