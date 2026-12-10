@if ($currentSchool?->logo_path && ! app(\App\Support\Tenancy\CurrentSchool::class)->isPlatform())
    <img src="{{ route('school.logo') }}" alt="" class="{{ $size }} shrink-0 rounded bg-white object-contain p-0.5">
@else
    <x-application-logo class="{{ $size }} shrink-0 fill-current" style="color: {{ ($onDark ?? false) ? '#fff' : 'var(--brand, #1f2937)' }}" />
@endif
