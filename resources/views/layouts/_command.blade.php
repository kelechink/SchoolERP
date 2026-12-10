{{-- Command palette: Ctrl/⌘ + K, or "/" when not typing. Jump to any screen or find a student, parent or staff member. --}}
@php
    $links = collect($nav['main'])->concat($nav['more'])->map(fn ($l) => ['label' => $l[0], 'url' => $l[1], 'type' => 'Go to'])->values();
    $actions = collect([
        auth()->user()->can('students.manage') ? ['label' => 'Add a student', 'url' => route('students.create'), 'type' => 'Action'] : null,
        auth()->user()->can('payments.record') && \Route::has('fees.payments.create') ? ['label' => 'Record a payment', 'url' => route('fees.payments.create'), 'type' => 'Action'] : null,
        auth()->user()->can('messages.send') && ($currentSchool?->hasModule('communication') ?? false) ? ['label' => 'Send a broadcast', 'url' => route('messages.compose'), 'type' => 'Action'] : null,
        auth()->user()->can('enquiries.manage') && ($currentSchool?->hasModule('enquiries') ?? false) ? ['label' => 'New enquiry', 'url' => route('enquiries.index').'#new', 'type' => 'Action'] : null,
        ['label' => 'My profile', 'url' => route('profile.edit'), 'type' => 'Action'],
    ])->filter()->values();
@endphp
<div x-data="commandPalette(@js(['links' => $links->concat($actions)->values(), 'search' => $isPlatform ? null : route('search')]))"
    @keydown.window.prevent.ctrl.k="toggle()" @keydown.window.prevent.meta.k="toggle()" @open-command.window="show()"
    @keydown.window.slash="if (!['INPUT','TEXTAREA','SELECT'].includes($event.target.tagName) && !$event.target.isContentEditable) { $event.preventDefault(); show() }">
    <div x-show="open" x-cloak class="fixed inset-0 z-[60] overflow-y-auto p-4 pt-[12vh]" role="dialog" aria-modal="true" aria-label="Search and jump">
        <div x-show="open" x-transition.opacity class="fixed inset-0 bg-gray-900/40 backdrop-blur-sm" @click="hide()"></div>
        <div x-show="open" x-transition class="relative mx-auto max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-black/5" @keydown.escape.stop="hide()">
            <div class="flex items-center gap-3 border-b border-gray-100 px-4">
                <svg viewBox="0 0 24 24" class="h-5 w-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
                <input x-ref="q" x-model="q" @input.debounce.200ms="find()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()"
                    class="h-14 flex-1 border-0 bg-transparent p-0 text-base placeholder:text-gray-400 focus:ring-0" placeholder="Search students, parents, staff, or jump to a page…" aria-label="Search" autocomplete="off">
                <span class="kbd">Esc</span>
            </div>
            <ul class="max-h-[50vh] overflow-y-auto p-2" role="listbox">
                <template x-for="(item, i) in items" :key="item.type + item.url + i">
                    <li role="option" :aria-selected="i === active">
                        <a :href="item.url" @mouseenter="active = i" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm" :class="i === active ? 'bg-indigo-600 text-white' : 'text-gray-800'">
                            <span class="w-14 shrink-0 text-[11px] font-medium uppercase tracking-wide" :class="i === active ? 'text-indigo-100' : 'text-gray-400'" x-text="item.type"></span>
                            <span class="min-w-0 flex-1 truncate font-medium" x-text="item.label"></span>
                            <span class="truncate text-xs" :class="i === active ? 'text-indigo-100' : 'text-gray-500'" x-text="item.sub || ''"></span>
                        </a>
                    </li>
                </template>
                <li x-show="!items.length" class="px-3 py-8 text-center text-sm text-gray-500" x-text="loading ? 'Searching…' : 'Nothing found. Try a name, admission number or phone.'"></li>
            </ul>
            <div class="flex items-center gap-4 border-t border-gray-100 bg-gray-50 px-4 py-2 text-[11px] text-gray-500">
                <span><span class="kbd">↑</span> <span class="kbd">↓</span> to move</span><span><span class="kbd">Enter</span> to open</span><span class="ms-auto"><span class="kbd">Ctrl</span> <span class="kbd">K</span> anywhere</span>
            </div>
        </div>
    </div>
</div>
<div id="nav-progress" aria-hidden="true"></div>
<script nonce="{{ Vite::cspNonce() }}">
    function commandPalette(cfg) {
        return {
            open: false, q: '', active: 0, items: [], found: [], loading: false, seq: 0,
            show() { this.open = true; this.q = ''; this.found = []; this.filter(); this.$nextTick(() => this.$refs.q.focus()); },
            hide() { this.open = false; },
            toggle() { this.open ? this.hide() : this.show(); },
            filter() {
                const t = this.q.trim().toLowerCase();
                const links = cfg.links.filter(l => !t || l.label.toLowerCase().includes(t));
                this.items = [...this.found, ...links].slice(0, 14);
                this.active = 0;
            },
            async find() {
                this.filter();
                if (!cfg.search || this.q.trim().length < 2) { this.found = []; this.filter(); return; }
                const n = ++this.seq; this.loading = true;
                try {
                    const r = await fetch(cfg.search + '?q=' + encodeURIComponent(this.q.trim()), { headers: { Accept: 'application/json' } });
                    if (n === this.seq && r.ok) { this.found = (await r.json()).results; this.filter(); }
                } catch (e) {} finally { if (n === this.seq) this.loading = false; }
            },
            move(d) { if (this.items.length) this.active = (this.active + d + this.items.length) % this.items.length; },
            go() { const it = this.items[this.active]; if (it) window.location = it.url; },
        };
    }
    // Page-load progress bar.
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || url.hash && url.pathname === location.pathname) return;
        document.getElementById('nav-progress')?.classList.add('go');
    });
    document.addEventListener('submit', (e) => { if (!e.defaultPrevented && e.target.target !== '_blank') document.getElementById('nav-progress')?.classList.add('go'); });
    // Downloads never unload the page: hide the bar again after a while.
    setInterval(() => { const b = document.getElementById('nav-progress'); if (b?.classList.contains('go') && (b.dataset.t = (+b.dataset.t || 0) + 1) > 8) { b.classList.remove('go'); b.dataset.t = 0; } else if (b && !b.classList.contains('go')) b.dataset.t = 0; }, 1000);
    window.addEventListener('pageshow', () => document.getElementById('nav-progress')?.classList.remove('go'));
</script>
