<x-page :title="'Register: '.$arm->label()" width="max-w-4xl">
    <form method="GET" class="flex items-end gap-2">
        <x-field name="date" label="Date" type="date" :value="$date->toDateString()" :max="now(config('figureedu.timezone'))->toDateString()" />
        <x-secondary-button type="submit">Open</x-secondary-button>
    </form>

    <form method="POST" action="{{ route('attendance.store', $arm) }}"
        x-data="register(@js(['arm' => $arm->ulid, 'date' => $date->toDateString(), 'syncUrl' => route('attendance.sync')]))" @submit.prevent="submit($el)">
        @csrf
        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
        <div class="flex flex-wrap items-center gap-3 text-sm mb-3">
            <button type="button" class="underline" data-tour="mark-all" @click="all('present')">Mark everyone present</button>
            <span x-show="pending > 0" class="text-amber-700" x-text="pending + ' register(s) saved on this device, waiting to send'"></span>
            <span x-show="message" class="text-green-700" x-text="message" role="status"></span>
            <span x-show="error" class="text-red-700" x-text="error" role="alert"></span>
        </div>
        <x-table :headers="['Student', 'Status', 'This term']">
            @foreach ($students as $s)
                @php($current = $records[$s->id]->status ?? 'present')
                <tr>
                    <td class="p-3 whitespace-nowrap">{{ $s->last_name }}, {{ $s->first_name }}</td>
                    <td class="p-2">
                        <fieldset class="flex flex-wrap gap-1"><legend class="sr-only">{{ $s->first_name }} {{ $s->last_name }}</legend>
                            @foreach (\App\Models\AttendanceRecord::STATUSES as $value => $label)
                                <label class="cursor-pointer">
                                    <input type="radio" class="peer sr-only" name="marks[{{ $s->ulid }}]" value="{{ $value }}" @checked($current === $value)>
                                    <span class="inline-block px-2 py-1 rounded border text-xs peer-checked:text-white
                                        {{ ['present' => 'peer-checked:bg-green-600', 'absent' => 'peer-checked:bg-red-600', 'late' => 'peer-checked:bg-amber-500', 'excused' => 'peer-checked:bg-gray-600'][$value] }}">{{ $label }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    </td>
                    <td class="p-3 text-xs text-gray-600 whitespace-nowrap">{{ $summary[$s->id]['present'] + $summary[$s->id]['late'] }} in, {{ $summary[$s->id]['absent'] }} absent</td>
                </tr>
            @endforeach
        </x-table>
        <div class="sticky bottom-0 bg-gray-100 py-3" data-tour="save-register"><x-primary-button>Save register</x-primary-button></div>
    </form>

    @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
            document.addEventListener('alpine:init', () => {
                Alpine.data('register', (cfg) => ({
                    pending: 0, message: null, error: null,
                    async init() {
                        window.addEventListener('online', () => this.flush());
                        await this.flush();
                    },
                    all(status) { this.$el.querySelectorAll('input[type=radio][value=' + status + ']').forEach(r => r.checked = true); },
                    async submit(form) {
                        this.error = null; this.message = null;
                        const marks = {};
                        new FormData(form).forEach((v, k) => { const m = k.match(/^marks\[(.+)\]$/); if (m) marks[m[1]] = v; });
                        await OfflineQueue.add('attendance', { arm: cfg.arm, date: cfg.date, marks });
                        await this.flush();
                        if (this.pending === 0 && !this.error) this.message = 'Register saved.';
                    },
                    async flush() {
                        const r = await OfflineQueue.flush('attendance', cfg.syncUrl);
                        this.pending = r.pending;
                        if (r.rejected.length) this.error = r.rejected[0].message;
                        else if (r.status === 419) this.error = 'Your session has ended. Sign in again to send the saved register.';
                        else if (r.pending && !navigator.onLine) this.message = 'You are offline. The register is saved on this device and will send when you reconnect.';
                    },
                }));
            });
        </script>
    @endpush
</x-page>
