{{-- Profile, the less-used pages (top layout only) and log out. --}}
@unless ($isPlatform)
    <x-dropdown-link :href="route('profile.edit')">{{ __('Profile') }}</x-dropdown-link>
    @foreach ($extra ?? [] as [$label, $url])
        <x-dropdown-link :href="$url">{{ $label }}</x-dropdown-link>
    @endforeach
@endunless
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('Log Out') }}</x-dropdown-link>
</form>
