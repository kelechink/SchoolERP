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
