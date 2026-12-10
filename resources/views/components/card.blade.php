@props(['title' => null, 'subtitle' => null])
<section {{ $attributes->merge(['class' => 'surface p-5 sm:p-6']) }}>
    @if ($title)
        <header class="mb-4">
            <h3 class="font-semibold text-gray-900">{{ $title }}</h3>
            @if ($subtitle)<p class="mt-0.5 text-sm text-gray-500">{{ $subtitle }}</p>@endif
        </header>
    @endif
    {{ $slot }}
</section>
