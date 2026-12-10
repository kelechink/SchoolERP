<script nonce="{{ Vite::cspNonce() }}">
    function chatThread(cfg) {
        return {
            posts: cfg.posts, body: '', whatsapp: false, sending: false, error: '', timer: null,
            last() { return this.posts.length ? this.posts[this.posts.length - 1].id : 0; },
            start() {
                this.scroll();
                this.timer = setInterval(() => { if (!document.hidden) this.poll(); }, 5000);
            },
            scroll() { this.$nextTick(() => { const l = this.$refs.list; if (l) l.scrollTop = l.scrollHeight; }); },
            add(list) {
                const seen = new Set(this.posts.map(p => p.id));
                const fresh = list.filter(p => !seen.has(p.id));
                if (fresh.length) { this.posts.push(...fresh); this.scroll(); }
            },
            async poll() {
                try {
                    const r = await fetch(cfg.poll + '?after=' + this.last(), { headers: { Accept: 'application/json' } });
                    if (r.ok) this.add((await r.json()).posts);
                } catch (e) {}
            },
            async send() {
                if (!this.body.trim() || this.sending) return;
                this.sending = true; this.error = '';
                try {
                    const r = await fetch(cfg.store, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ body: this.body, whatsapp: this.whatsapp }),
                    });
                    const data = await r.json();
                    if (!r.ok) { this.error = data.message || 'Could not send. Try again.'; return; }
                    this.add([data.post]); this.body = ''; this.whatsapp = false;
                } catch (e) { this.error = 'No connection. Try again.'; } finally { this.sending = false; }
            },
        };
    }
    @isset($guardianSearch)
    function guardianPicker() {
        return {
            q: '', results: [], picked: '',
            async search() {
                if (this.q.trim().length < 2) { this.results = []; return; }
                const r = await fetch(@js($guardianSearch) + '?q=' + encodeURIComponent(this.q), { headers: { Accept: 'application/json' } });
                if (r.ok) this.results = (await r.json()).results;
            },
        };
    }
    @endisset
</script>
