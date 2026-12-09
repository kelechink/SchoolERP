@props(['title' => null, 'subtitle' => null])
<section {{ $attributes->merge(['class' => 'bg-white shadow-sm rounded-lg p-4 sm:p-6']) }}>
    @if ($title)
        <header class="mb-4">
            <h3 class="font-medium text-gray-900">{{ $title }}</h3>
            @if ($subtitle)<p class="text-sm text-gray-600">{{ $subtitle }}</p>@endif
        </header>
    @endif
    {{ $slot }}
</section>
