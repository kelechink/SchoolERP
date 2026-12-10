@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => null, 'help' => null])
@php($id = $attributes->get('id', str_replace(['[', ']'], ['_', ''], $name)))
@php($selected = (string) old($name, $value))
<div {{ $attributes->only('class') }}>
    @if ($label)<x-input-label :for="$id" :value="$label" />@endif
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->except(['class', 'id'])->merge(['class' => 'mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500']) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected($selected === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
    @if ($help)<p class="mt-1 text-xs text-gray-500">{{ $help }}</p>@endif
    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
