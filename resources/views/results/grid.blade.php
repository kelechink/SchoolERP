<x-page :title="$arm->label().' · '.$subject->name" width="max-w-6xl">
    <p class="text-sm text-gray-600">{{ $term->label() }} · Type a score and move on; each cell saves by itself. Leave a cell empty for "not taken".</p>

    @if ($locked)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800" role="alert">
            These results are published.
            @if ($canOverride) Any change needs a reason and is recorded. @else Scores can no longer be changed. Ask the principal. @endif
        </p>
    @endif

    <div x-data="scoreGrid(@js([
            'saveUrl' => route('results.grid.save', [$arm, $subject]),
            'syncUrl' => route('results.sync'),
            'arm' => $arm->ulid,
            'subject' => $subject->ulid,
            'locked' => $locked,
            'canEdit' => ! $locked || $canOverride,
            'max' => $components->pluck('max_score', 'id'),
        ]))" x-init="init()" class="space-y-3">
        <div class="flex flex-wrap items-center gap-3 text-sm">
            <span x-show="pending > 0" class="text-amber-700" x-text="pending + ' change(s) waiting to sync'"></span>
            <span x-show="!online" class="text-red-700">Offline: changes are kept on this device and sent when you reconnect.</span>
            <span x-show="error" class="text-red-700" x-text="error" role="alert"></span>
        </div>

        <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-500">
                    <tr>
                        <th class="p-2 font-medium sticky left-0 bg-gray-50">Student</th>
                        @foreach ($components as $c)
                            <th class="p-2 font-medium text-center whitespace-nowrap">{{ $c->name }}<br><span class="text-xs">/{{ rtrim(rtrim(number_format($c->max_score, 2), '0'), '.') }}</span></th>
                        @endforeach
                        <th class="p-2 font-medium text-center">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($students as $student)
                        <tr data-student="{{ $student->ulid }}">
                            <td class="p-2 sticky left-0 bg-white whitespace-nowrap">{{ $student->last_name }}, {{ $student->first_name }}</td>
                            @foreach ($components as $c)
                                @php($v = $scores[$student->id.'|'.$c->id] ?? null)
                                <td class="p-1 text-center">
                                    <input type="number" inputmode="decimal" step="0.5" min="0" max="{{ $c->max_score }}"
                                        aria-label="{{ $student->first_name }} {{ $student->last_name }}, {{ $c->name }}"
                                        value="{{ $v === null ? '' : rtrim(rtrim(number_format($v, 2), '0'), '.') }}"
                                        data-component="{{ $c->id }}"
                                        @change="save($event.target, '{{ $student->ulid }}', {{ $c->id }})"
                                        @if ($locked && ! $canOverride) disabled @endif
                                        class="w-20 text-center border-gray-300 rounded-md text-sm">
                                </td>
                            @endforeach
                            <td class="p-2 text-center font-medium" x-text="total('{{ $student->ulid }}')"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('scoreGrid', (cfg) => ({
                    pending: 0, online: navigator.onLine, error: null, tick: 0,
                    init() {
                        window.addEventListener('online', () => { this.online = true; this.flush(); });
                        window.addEventListener('offline', () => { this.online = false; });
                        this.pending = this.queue().length;
                        this.flush();
                    },
                    key() { return 'figureedu.scores.' + cfg.arm + '.' + cfg.subject; },
                    queue() { try { return JSON.parse(localStorage.getItem(this.key()) || '[]'); } catch (e) { return []; } },
                    store(q) { localStorage.setItem(this.key(), JSON.stringify(q)); this.pending = q.length; },
                    total(student) {
                        this.tick;
                        let t = 0, any = false;
                        document.querySelectorAll('tr[data-student="' + student + '"] input').forEach(i => { if (i.value !== '') { t += parseFloat(i.value); any = true; } });
                        return any ? Math.round(t * 100) / 100 : '';
                    },
                    async save(input, student, component) {
                        this.tick++; this.error = null;
                        const value = input.value === '' ? null : parseFloat(input.value);
                        if (value !== null && (isNaN(value) || value < 0 || value > cfg.max[component])) {
                            input.classList.add('border-red-500'); this.error = 'Score must be between 0 and ' + cfg.max[component] + '.'; return;
                        }
                        input.classList.remove('border-red-500');
                        let reason = null;
                        if (cfg.locked) {
                            reason = prompt('Results are published. Why are you changing this score?');
                            if (!reason) { this.error = 'A reason is required to change a published score.'; return; }
                        }
                        const change = { client_id: (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()), arm: cfg.arm, subject: cfg.subject, student, component, value, reason };
                        const q = this.queue(); q.push(change); this.store(q);
                        await this.flush();
                    },
                    async flush() {
                        const q = this.queue();
                        if (!q.length || !navigator.onLine) return;
                        try {
                            const res = await fetch(cfg.syncUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ changes: q }) });
                            if (!res.ok) { this.error = 'Could not save (' + res.status + '). Your changes are kept and will retry.'; return; }
                            const data = await res.json();
                            const done = new Set(data.results.map(r => r.client_id));
                            const rejected = data.results.filter(r => r.outcome === 'rejected');
                            if (rejected.length) this.error = rejected[0].message;
                            this.store(this.queue().filter(c => !done.has(c.client_id)));
                        } catch (e) { this.online = navigator.onLine; }
                    },
                }));
            });
        </script>
    @endpush
</x-page>
