@props(['href', 'variant' => 'primary'])
<a href="{{ $href }}" {{ $attributes->class([
    'inline-flex items-center px-4 py-2 rounded-md text-xs font-semibold uppercase tracking-widest',
    'bg-indigo-700 text-white hover:bg-indigo-800' => $variant === 'primary',
    'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50' => $variant === 'secondary',
]) }}>{{ $slot }}</a>
