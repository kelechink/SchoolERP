<x-portal title="School bus">
    @if ($riders->isEmpty())
        <p class="rounded-lg bg-white p-4 text-sm">None of your children ride the school bus. Speak to the school office to add them.</p>
    @else
        @if ($riders->count() > 1)
            <nav class="flex flex-wrap gap-2 text-sm">
                @foreach ($riders as $c)
                    <a href="{{ route('portal.bus', ['child' => $c->ulid]) }}" class="rounded-full px-3 py-1 {{ $c->id === $child->id ? 'bg-indigo-700 text-white' : 'bg-white shadow-sm' }}">{{ $c->first_name }}</a>
                @endforeach
            </nav>
        @endif
        <div x-data="parentBus('{{ route('portal.bus.status', ['child' => $child->ulid]) }}')" class="space-y-3">
            <div class="rounded-lg bg-white p-4 text-sm shadow-sm" role="status" aria-live="polite">
                <p class="font-semibold">{{ $child->first_name }} · {{ $assignment?->route?->name }} · stop: {{ $assignment?->stop?->name }}</p>
                <p x-show="s.running" x-text="s.bus + ', ' + s.kind" class="text-gray-600"></p>
                <p x-show="s.boarded" class="text-green-700" x-text="'Boarded at ' + s.boarded"></p>
                <p x-show="s.dropped" class="text-green-700" x-text="'Dropped off at ' + s.dropped"></p>
                <p x-show="s.message" class="mt-1 font-medium text-amber-800" x-text="s.message"></p>
                <p x-show="s.position" class="mt-1 text-gray-500" x-text="'Updated ' + updated"></p>
            </div>
            <div x-show="s.running" x-ref="map" class="h-80 rounded-lg bg-gray-200" role="img" aria-label="Map showing the school bus"></div>
            <p class="text-xs text-gray-500">You get a message when {{ $child->first_name }} boards, when the bus is near your stop and when {{ $child->first_name }} is dropped off. The bus shows on the map only while it is on a trip.</p>
        </div>
        @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            function parentBus(url) {
                return {
                    s: {}, M: null, map: null, marker: null, updated: '',
                    async init() { await this.load(); setInterval(() => this.load(), 15000); },
                    async load() {
                        const r = await fetch(url, { headers: { Accept: 'application/json' } }).catch(() => null);
                        if (!r || !r.ok) return;
                        this.s = await r.json();
                        if (!this.s.running) return;
                        await this.$nextTick();
                        if (!this.map) {
                            this.M = await window.loadBusMap();
                            this.map = this.M.map(this.$refs.map);
                            if (this.s.stop) { this.M.stop(this.map, this.s.stop.lat, this.s.stop.lng, 'Your stop: ' + this.s.stop.name); this.map.setView([this.s.stop.lat, this.s.stop.lng], 14); }
                        }
                        if (this.marker) { this.marker.remove(); this.marker = null; }
                        if (this.s.position) {
                            this.marker = this.M.bus(this.map, this.s.position.lat, this.s.position.lng, this.s.bus);
                            const pts = [[this.s.position.lat, this.s.position.lng]];
                            if (this.s.stop) pts.push([this.s.stop.lat, this.s.stop.lng]);
                            this.M.fit(this.map, pts);
                            this.updated = new Date(this.s.position.at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
                        }
                    },
                };
            }
        </script>
        @endpush
    @endif
</x-portal>
