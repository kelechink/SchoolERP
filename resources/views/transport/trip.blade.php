@php($tz = config('figureedu.timezone'))
<x-page :title="$trip->bus->name.' · '.ucfirst($trip->kind).' trip, '.$trip->started_at->setTimezone($tz)->format('D j M Y')">
    @include('transport._nav')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div x-data="{ async init() { const M = await window.loadBusMap(); const m = M.map(this.$refs.map); const stops = @js($trip->route?->stops->map(fn ($s) => [$s->latitude, $s->longitude, $s->name])->values() ?? []); stops.forEach(([a, b, n]) => M.stop(m, a, b, n)); const path = @js($path); if (path.length) { M.line(m, path); const [la, ln] = path[path.length - 1]; M.bus(m, la, ln, @js($trip->bus->name)); } M.fit(m, path.length ? path : stops.map(([a, b]) => [a, b])); } }">
                <div x-ref="map" class="h-96 rounded-lg bg-gray-200 shadow-sm" role="img" aria-label="Map of the bus's path on this trip"></div>
            </div>
            <p class="mt-2 text-sm text-gray-600">{{ $trip->route?->name }} · started {{ $trip->started_at->setTimezone($tz)->format('g:ia') }} by {{ $trip->starter?->name }} · {{ $trip->ended_at ? 'ended '.$trip->ended_at->setTimezone($tz)->format('g:ia') : 'still running' }} · {{ $path->count() }} positions</p>
        </div>
        <x-card title="Boarding and drop-off">
            <ul class="space-y-2 text-sm">
                @forelse ($events as $e)
                    <li><span class="font-medium">{{ $e->happened_at->setTimezone($tz)->format('g:ia') }}</span> {{ $e->student?->fullName() }} {{ $e->event === 'boarded' ? 'boarded' : 'dropped off' }} {{ $e->stop ? 'at '.$e->stop->name : '' }}
                        <span class="text-gray-500">({{ $e->method === 'scan' ? 'card scanned' : 'ticked' }} by {{ $e->user?->name }})</span></li>
                @empty
                    <li class="text-gray-500">No one marked on or off.</li>
                @endforelse
            </ul>
        </x-card>
    </div>
</x-page>
