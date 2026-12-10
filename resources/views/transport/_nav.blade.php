@php($tabs = ['transport.index' => 'Live board', 'transport.routes' => 'Routes and stops', 'transport.buses' => 'Buses', 'transport.trips' => 'Trip history'])
<nav class="flex flex-wrap gap-2 text-sm" aria-label="Transport">
    @foreach ($tabs as $route => $label)
        <a href="{{ route($route) }}" class="rounded-md px-3 py-1.5 {{ request()->routeIs($route) || request()->routeIs($route.'.*') ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 shadow-sm' }}">{{ $label }}</a>
    @endforeach
    @can('transport.drive')<a href="{{ route('bus.index') }}" class="rounded-md bg-white px-3 py-1.5 text-gray-700 shadow-sm">Crew screen</a>@endcan
</nav>
