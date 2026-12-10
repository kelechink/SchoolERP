<x-page :title="$trip->bus->name.' · '.\App\Models\BusTrip::KINDS[$trip->kind]" width="max-w-xl">
    <div x-data="crewTrip(@js(['manifest' => $manifest, 'locationUrl' => route('bus.location', $trip), 'markUrl' => route('bus.mark', $trip), 'kind' => $trip->kind]))" class="space-y-4">
        <div class="rounded-lg p-4 text-sm shadow-sm" :class="gps === 'ok' ? 'bg-green-50 text-green-800' : 'bg-amber-50 text-amber-900'" role="status">
            <p class="font-semibold" x-text="gpsText()"></p>
            <p x-show="lastSent" x-text="'Last position sent ' + lastSent"></p>
            <p class="mt-1">Keep this page open until the trip ends.</p>
        </div>

        <div x-show="note" x-cloak class="rounded-md p-3 text-sm" :class="noteError ? 'bg-red-50 text-red-800' : 'bg-indigo-50 text-indigo-900'" x-text="note" role="alert"></div>

        <div class="flex gap-2">
            <button type="button" x-show="canScan" @click="scan()" class="flex-1 rounded-md bg-indigo-700 px-4 py-3 font-semibold text-white">Scan ID card</button>
        </div>
        <video x-ref="video" x-show="scanning" x-cloak class="w-full rounded-md" playsinline muted></video>

        <p class="text-sm text-gray-600"><span x-text="onBoard()"></span> on board · <span x-text="manifest.length"></span> on this trip</p>
        <ul class="divide-y divide-gray-100 rounded-lg bg-white shadow-sm">
            <template x-for="s in manifest" :key="s.id">
                <li class="flex items-center justify-between gap-3 p-3">
                    <div class="min-w-0">
                        <p class="truncate font-medium" x-text="s.name"></p>
                        <p class="text-xs text-gray-500" x-text="s.stop"></p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <button type="button" x-show="!s.boarded" @click="mark(s.id, 'boarded', 'list')" class="rounded-md bg-green-600 px-3 py-2 text-sm font-semibold text-white">Boarded</button>
                        <button type="button" x-show="s.boarded && !s.dropped" @click="mark(s.id, 'dropped', 'list')" class="rounded-md bg-gray-700 px-3 py-2 text-sm font-semibold text-white">Dropped off</button>
                        <span x-show="s.dropped" class="text-sm text-gray-500">Dropped off</span>
                    </div>
                </li>
            </template>
        </ul>

        <form method="POST" action="{{ route('bus.end', $trip) }}" data-confirm="End this trip? Parents will stop seeing the bus.">@csrf
            <button class="w-full rounded-md border border-red-300 bg-white px-4 py-3 font-semibold text-red-700">End trip</button>
        </form>
    </div>

    @push('scripts')
    <script nonce="{{ Vite::cspNonce() }}">
        function crewTrip(cfg) {
            const token = () => document.querySelector('meta[name=csrf-token]').content;
            const post = (url, body) => fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token() }, body: JSON.stringify(body) });
            return {
                manifest: cfg.manifest, gps: 'waiting', lastSent: null, latest: null, sentAt: 0, note: '', noteError: false,
                canScan: 'BarcodeDetector' in window && !!navigator.mediaDevices, scanning: false,
                init() {
                    if (!window.isSecureContext) { this.gps = 'insecure'; return; }
                    if (!navigator.geolocation) { this.gps = 'none'; return; }
                    navigator.geolocation.watchPosition((p) => { this.latest = p.coords; this.gps = 'ok'; this.send(); },
                        (e) => { this.gps = e.code === 1 ? 'denied' : 'lost'; }, { enableHighAccuracy: true, maximumAge: 10000, timeout: 30000 });
                    setInterval(() => this.send(true), 15000);
                    // Ask the phone not to sleep while the trip runs.
                    if ('wakeLock' in navigator) { const lock = () => navigator.wakeLock.request('screen').catch(() => {}); lock(); document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && lock()); }
                },
                gpsText() {
                    return { ok: 'Sharing the bus location', waiting: 'Finding your location…', denied: 'Location is blocked. Allow location for this site in your browser settings.', lost: 'Location lost. Move to open sky or check location is on.', none: 'This phone cannot share its location.', insecure: 'Location needs a secure (https) connection to the school site.' }[this.gps];
                },
                async send(force = false) {
                    if (!this.latest || (!force && Date.now() - this.sentAt < 15000)) return;
                    this.sentAt = Date.now();
                    const r = await post(cfg.locationUrl, { latitude: this.latest.latitude, longitude: this.latest.longitude, accuracy: this.latest.accuracy }).catch(() => null);
                    if (r && r.ok) this.lastSent = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
                    else if (r && r.status === 422) location.href = '{{ route('bus.index') }}';
                },
                onBoard() { return this.manifest.filter((s) => s.boarded && !s.dropped).length; },
                async mark(student, event, method) {
                    this.note = ''; this.noteError = false;
                    const r = await post(cfg.markUrl, { student, event, method }).catch(() => null);
                    if (!r) { this.note = 'No connection. Try again.'; this.noteError = true; return; }
                    const data = await r.json().catch(() => ({}));
                    if (!r.ok) { this.note = data.message || Object.values(data.errors || {})[0]?.[0] || 'Could not save.'; this.noteError = true; return; }
                    this.manifest = data.manifest;
                    this.note = data.name + (event === 'boarded' ? ' boarded.' : ' dropped off.') + ' Parents have been told.';
                },
                async scan() {
                    this.scanning = true;
                    const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                    const video = this.$refs.video; video.srcObject = stream; await video.play();
                    const detector = new BarcodeDetector({ formats: ['qr_code'] });
                    const tick = async () => {
                        if (!this.scanning) return;
                        const found = await detector.detect(video).catch(() => []);
                        if (found.length) {
                            this.scanning = false; stream.getTracks().forEach((t) => t.stop());
                            const code = found[0].rawValue, id = code.replace(/^FE-STU:/, '');
                            const s = this.manifest.find((m) => m.id === id);
                            // Morning: scanning boards; afternoon: a child on board is dropped off.
                            await this.mark(code, s && s.boarded && !s.dropped ? 'dropped' : 'boarded', 'scan');
                            return;
                        }
                        requestAnimationFrame(tick);
                    };
                    tick();
                },
            };
        }
    </script>
    @endpush
</x-page>
