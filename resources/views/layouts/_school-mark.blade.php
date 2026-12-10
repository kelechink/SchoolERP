@if ($currentSchool?->logo_path && ! app(\App\Support\Tenancy\CurrentSchool::class)->isPlatform())
    <img src="{{ route('school.logo') }}" alt="" class="{{ $size }} shrink-0 rounded bg-white object-contain p-0.5">
@else
    <x-application-logo class="{{ $size }} shrink-0 fill-current" style="{{ ($onDark ?? false) ? 'color: #fff; --logo-ink: rgb(var(--brand-800, 30 41 59))' : 'color: rgb(var(--brand-600, 79 70 229))' }}" />
@endif
