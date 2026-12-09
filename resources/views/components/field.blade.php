@props(['name', 'label', 'type' => 'text', 'value' => null, 'help' => null])
@php($id = $attributes->get('id', str_replace(['[', ']'], ['_', ''], $name)))
<div {{ $attributes->only('class') }}>
    <x-input-label :for="$id" :value="$label" />
    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" {{ $attributes->except(['class', 'id'])->merge(['class' => 'mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500']) }}>{{ old($name, $value) }}</textarea>
    @else
        <x-text-input :id="$id" :name="$name" :type="$type" :value="old($name, $value)" {{ $attributes->except(['class', 'id'])->merge(['class' => 'mt-1 block w-full']) }} />
    @endif
    @if ($help)<p class="mt-1 text-xs text-gray-500">{{ $help }}</p>@endif
    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
