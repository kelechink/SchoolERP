<x-page title="Transport">
    @include('transport._nav')
    @if ($buses->isEmpty())
        <x-card title="Set up school buses">
            <ol class="list-decimal space-y-1 ps-5 text-sm text-gray-700">
                <li><a href="{{ route('transport.routes') }}" class="text-indigo-700 underline">Add a route</a> and its stops (tap the map to place each stop).</li>
                <li>Put children on the route at their stop.</li>
                <li><a href="{{ route('transport.buses') }}" class="text-indigo-700 underline">Add the bus</a> with its driver and escort, and give them a login with the "Bus driver / escort" role.</li>
                <li>The crew opens the crew screen on their phone and starts each trip. Parents follow the bus in the portal and get a message when their child boards, when the bus is near their stop and when their child is dropped off.</li>
            </ol>
        </x-card>
    @else
        <div x-data="liveBoard('{{ route('transport.live') }}', @js($routes->flatMap(fn ($r) => $r->stops->map(fn ($s) => [$s->latitude, $s->longitude, $r->name.': '.$s->name]))->values()))" class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2"><div x-ref="map" class="h-[28rem] rounded-lg bg-gray-200 shadow-sm" role="img" aria-label="Map of buses on the road"></div></div>
            <div class="space-y-3">
                <p class="text-sm text-gray-600">{{ $buses->count() }} bus(es), {{ $riders }} children on routes. Updates every 15 seconds.</p>
                <template x-if="trips.length === 0"><x-card><p class="text-sm text-gray-500">No bus is on a trip right now.</p></x-card></template>
                <template x-for="t in trips" :key="t.bus">
                    <a :href="t.url" class="block rounded-lg bg-white p-4 text-sm shadow-sm hover:ring-2 hover:ring-indigo-200">
                        <p class="font-semibold" x-text="t.bus + ' · ' + t.route"></p>
                        <p class="text-gray-600" x-text="t.kind + ', started ' + t.started + ' · ' + t.on_board + ' on board'"></p>
                        <p x-show="t.stale" class="mt-1 font-medium text-red-700" x-text="'No location ' + (t.last_seen ? 'since ' + t.last_seen : 'yet') + '. Parents see “location unavailable”.'"></p>
                        <p x-show="!t.stale" class="mt-1 text-green-700" x-text="'Live · seen ' + t.last_seen"></p>
                    </a>
                </template>
            </div>
        </div>
        @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            function liveBoard(url, stops) {
                return {
                    trips: [], map: null, M: null, markers: [],
                    async init() {
                        this.M = await window.loadBusMap();
                        this.map = this.M.map(this.$refs.map);
                        stops.forEach(([la, ln, n]) => this.M.stop(this.map, la, ln, n));
                        this.M.fit(this.map, stops.map(([la, ln]) => [la, ln]));
                        await this.load();
                        setInterval(() => this.load(), 15000);
                    },
                    async load() {
                        const r = await fetch(url, { headers: { Accept: 'application/json' } });
                        if (!r.ok) return;
                        this.trips = (await r.json()).trips;
                        this.markers.forEach((m) => m.remove());
                        this.markers = this.trips.filter((t) => t.position).map((t) => this.M.bus(this.map, t.position.lat, t.position.lng, t.bus));
                    },
                };
            }
        </script>
        @endpush
    @endif
</x-page>
