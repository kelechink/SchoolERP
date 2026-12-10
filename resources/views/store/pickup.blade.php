@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Pickup desk" width="max-w-3xl">
    @include('inventory._nav')
    <div x-data="pickupDesk(@js(['orders' => $orders, 'syncUrl' => route('store.pickup.sync')]))" class="space-y-4">
        <p class="text-sm text-gray-600">{{ count($orders) }} order(s) downloaded {{ $downloadedAt->timezone(config('figureedu.timezone'))->format('g:ia') }}. This page works with no signal once it has been opened: hand-overs are kept on this phone and sent when you reconnect.</p>
        <p x-show="pending > 0" class="rounded-md bg-amber-50 p-3 text-sm text-amber-900" x-text="'Offline: ' + pending + ' hand-over(s) waiting to send'"></p>
        <p x-show="message" class="rounded-md bg-green-50 p-3 text-sm text-green-800" x-text="message" role="status"></p>
        <p x-show="error" class="rounded-md bg-red-50 p-3 text-sm text-red-800" x-text="error" role="alert"></p>

        <x-card title="Scan or type the pickup code">
            <form @submit.prevent="find()" class="flex flex-wrap items-end gap-3">
                <div><x-input-label for="code" value="Pickup code" /><input id="code" x-model="code" autocomplete="off" autocapitalize="characters" class="mt-1 block w-48 rounded-md border-gray-300 font-mono uppercase tracking-widest"></div>
                <x-primary-button>Find</x-primary-button>
                <button type="button" x-show="canScan" @click="scan()" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase">Scan QR</button>
            </form>
            <video x-ref="video" x-show="scanning" class="mt-3 w-full max-w-sm rounded" playsinline muted></video>
        </x-card>

        <template x-if="order">
            <x-card>
                <p class="font-medium"><span x-text="order.number"></span> · <span x-text="order.student || 'No student'"></span></p>
                <p class="text-sm" :class="order.paid ? 'text-green-700' : 'text-amber-700'" x-text="order.paid ? 'Paid' : 'Not paid: take ' + naira(order.total) + ' before handing over'"></p>
                <table class="mt-3 min-w-full text-sm">
                    <thead class="text-left text-gray-500"><tr><th class="p-2">Item</th><th class="p-2">Still to collect</th><th class="p-2">Hand over</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="item in order.items" :key="item.id">
                            <tr><td class="p-2" x-text="item.name"></td><td class="p-2" x-text="item.remaining"></td>
                                <td class="p-2"><input type="number" min="0" :max="item.remaining" x-model.number="qty[item.id]" class="w-20 rounded-md border-gray-300 text-sm"></td></tr>
                        </template>
                    </tbody>
                </table>
                <div class="mt-3 flex flex-wrap items-end gap-3">
                    <template x-if="!order.paid">
                        <label class="text-sm">Paid by <select x-model="payment" class="ml-1 rounded-md border-gray-300 text-sm"><option value="cash">Cash</option><option value="pos">POS</option><option value="transfer">Transfer</option></select></label>
                    </template>
                    <x-primary-button type="button" @click="handOver()">Hand over</x-primary-button>
                    <a :href="order.url" class="text-sm text-indigo-700 underline">Open the order</a>
                </div>
            </x-card>
        </template>
    </div>

    @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            document.addEventListener('alpine:init', () => {
                Alpine.data('pickupDesk', (cfg) => ({
                    orders: cfg.orders, code: '', order: null, qty: {}, payment: 'cash', pending: 0, message: null, error: null,
                    canScan: 'BarcodeDetector' in window && !!navigator.mediaDevices, scanning: false,
                    async init() { window.addEventListener('online', () => this.flush()); await this.flush(); },
                    naira(k) { return '₦' + (k / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 }); },
                    norm(c) { return (c || '').toUpperCase().replace(/[^A-Z0-9]/g, ''); },
                    find() {
                        this.error = null; this.message = null;
                        const o = this.orders.find((x) => x.code === this.norm(this.code));
                        if (!o) { this.order = null; this.error = 'No order with that code was downloaded. Check the code, or reload this page when online.'; return; }
                        if (o.items.every((i) => i.remaining === 0)) { this.order = null; this.error = 'This pickup code has already been used: order ' + o.number + ' is collected.'; return; }
                        this.order = o; this.qty = {}; o.items.forEach((i) => this.qty[i.id] = i.remaining);
                    },
                    async handOver() {
                        const quantities = {}; let any = false;
                        this.order.items.forEach((i) => { const q = Math.min(i.remaining, Math.max(0, parseInt(this.qty[i.id] || 0))); quantities[i.id] = q; if (q) any = true; });
                        if (!any) { this.error = 'Choose at least one item.'; return; }
                        await OfflineQueue.add('pickup', { code: this.order.code, quantities, payment: this.order.paid ? null : this.payment });
                        // Mark it here too, so the same code cannot be used twice on this phone while offline.
                        this.order.items.forEach((i) => i.remaining -= quantities[i.id]);
                        this.order.paid = true;
                        const number = this.order.number; this.order = null; this.code = '';
                        await this.flush();
                        if (!this.error) this.message = this.pending ? number + ' handed over (saved on this phone).' : number + ' handed over.';
                    },
                    async flush() {
                        const r = await OfflineQueue.flush('pickup', cfg.syncUrl);
                        this.pending = r.pending;
                        if (r.rejected.length) this.error = 'Not accepted: ' + r.rejected.map((x) => x.message).join(' ');
                        else if (r.status === 419) this.error = 'Your session has ended. Sign in again to send the saved hand-overs.';
                    },
                    async scan() {
                        this.scanning = true;
                        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                        const video = this.$refs.video; video.srcObject = stream; await video.play();
                        const detector = new BarcodeDetector({ formats: ['qr_code'] });
                        const tick = async () => {
                            if (!this.scanning) return;
                            const found = await detector.detect(video).catch(() => []);
                            if (found.length) { this.code = found[0].rawValue; this.scanning = false; stream.getTracks().forEach((t) => t.stop()); this.find(); return; }
                            requestAnimationFrame(tick);
                        };
                        tick();
                    },
                }));
            });
        </script>
    @endpush
</x-page>
