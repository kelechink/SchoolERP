{{-- Profile, the less-used pages (top layout only) and log out. --}}
@unless ($isPlatform)
    <x-dropdown-link :href="route('profile.edit')">{{ __('Profile') }}</x-dropdown-link>
    @foreach ($extra ?? [] as [$label, $url])
        <x-dropdown-link :href="$url">{{ $label }}</x-dropdown-link>
    @endforeach
    @php($menuCampuses = auth()->user()?->group_person ? app(\App\Services\Campus\CampusGroups::class)->campuses(app(\App\Support\Tenancy\CurrentSchool::class)->get()) : collect())
    @if ($menuCampuses->count() > 1)
        <div class="border-t border-gray-100 px-4 pb-1 pt-2 text-[11px] font-medium uppercase tracking-wide text-gray-400">Switch campus</div>
        @foreach ($menuCampuses->where('id', '!=', app(\App\Support\Tenancy\CurrentSchool::class)->id()) as $c)
            <form method="POST" action="{{ route('campus.switch', $c->slug) }}">@csrf
                <button class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">{{ $c->campusLabel() }}</button>
            </form>
        @endforeach
    @endif
@endunless
<x-dropdown-link :href="route('security.show')">Sign-in and security</x-dropdown-link>
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('Log Out') }}</x-dropdown-link>
</form>
