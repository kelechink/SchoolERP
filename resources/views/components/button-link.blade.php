@props(['href', 'variant' => 'primary'])
<a href="{{ $href }}" {{ $attributes->class(['btn', 'btn-primary' => $variant === 'primary', 'btn-secondary' => $variant === 'secondary', 'btn-ghost' => $variant === 'ghost']) }}>{{ $slot }}</a>
