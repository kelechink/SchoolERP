@props(['title', 'width' => 'max-w-7xl', 'actions' => null])
<x-app-layout>
    <x-slot name="title">{{ $title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $title }}</h2>
            @if ($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endif
        </div>
    </x-slot>
    <div class="py-6 sm:py-10">
        <div class="{{ $width }} mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-flash />
            {{ $slot }}
        </div>
    </div>
</x-app-layout>
