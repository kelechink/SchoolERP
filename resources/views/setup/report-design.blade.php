<x-page :title="'Report card design · '.$section->name" width="max-w-7xl">
    <p class="text-sm text-gray-600">
        Pick a template, then choose what shows and in what order. The preview uses sample data with your logo, CA columns and grading scale.
        @if ($observes) This section records observations, so the scores block shows each child's level and the teacher's note. @endif
    </p>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,26rem)_1fr]"
         x-data="reportDesigner(@js([
            'design' => $design,
            'presets' => $presets,
            'blockNames' => $blocks,
            'previewUrl' => route('setup.report-design.preview', $section),
         ]))" x-init="refresh(0)">
        <form x-ref="form" method="POST" action="{{ route('setup.report-design.update', $section) }}" enctype="multipart/form-data" class="space-y-5" @input="refresh()" @change="refresh()">
            @csrf @method('PUT')

            <section class="surface p-5 space-y-3">
                <h2 class="text-sm font-semibold text-gray-900">Template</h2>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($presets as $key => $p)
                        <label class="cursor-pointer">
                            <input type="radio" name="preset" value="{{ $key }}" class="peer sr-only" x-model="design.preset" @change="applyPreset('{{ $key }}')">
                            <span class="block h-full rounded-lg border border-gray-200 p-3 text-left peer-checked:border-indigo-600 peer-checked:ring-1 peer-checked:ring-indigo-600 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500">
                                <span class="flex items-center gap-2 text-sm font-medium text-gray-900"><span class="h-3 w-3 rounded-full" style="background: {{ $p['accent'] }}"></span>{{ $p['label'] }}</span>
                                <span class="mt-1 block text-xs text-gray-500">{{ $p['description'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="text-gray-700">Style</span>
                        <select name="style" x-model="design.style" class="input mt-1 w-full">
                            <option value="classic">Classic (bordered)</option>
                            <option value="modern">Modern (colour band)</option>
                            <option value="compact">Compact (small type)</option>
                        </select>
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700">Colour</span>
                        <span class="mt-1 flex items-center gap-2">
                            <input type="color" x-model="design.accent" class="h-9 w-12 cursor-pointer rounded border border-gray-300" aria-label="Accent colour">
                            <input type="text" name="accent" x-model="design.accent" class="input w-full font-mono text-xs" pattern="#[0-9a-fA-F]{6}" aria-label="Accent colour code">
                        </span>
                    </label>
                </div>
                <label class="block text-sm">
                    <span class="text-gray-700">Title</span>
                    <input type="text" name="title" x-model="design.title" maxlength="60" class="input mt-1 w-full" placeholder="Report sheet">
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="text-gray-700">Logo</span>
                        <select name="logo" x-model="design.logo" class="input mt-1 w-full">
                            @foreach ($logos as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    <label class="mt-6 inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="photo" value="0">
                        <input type="checkbox" name="photo" value="1" x-model="design.photo" class="rounded border-gray-300 text-indigo-600"> Student photo
                    </label>
                    <label class="col-span-2 inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="year_summary" value="0">
                        <input type="checkbox" name="year_summary" value="1" x-model="design.year_summary" class="rounded border-gray-300 text-indigo-600"> Whole-year summary on the last term's report (each term's total, the year's average and promotion)
                    </label>
                </div>
            </section>

            <section class="surface p-5">
                <h2 class="text-sm font-semibold text-gray-900">Blocks and order</h2>
                <p class="text-xs text-gray-500">Tick what shows. Use the arrows to move a block up or down the page.</p>
                <ul class="mt-3 divide-y divide-gray-100 rounded-lg border border-gray-200">
                    <template x-for="(key, i) in order" :key="key">
                        <li class="flex items-center gap-3 px-3 py-2 text-sm">
                            <input type="checkbox" name="blocks[]" :value="key" :checked="design.blocks.includes(key)" @change="toggle(key, $event.target.checked)" class="rounded border-gray-300 text-indigo-600" :aria-label="blockNames[key]">
                            <span class="flex-1" :class="design.blocks.includes(key) ? 'text-gray-900' : 'text-gray-400'" x-text="blockNames[key]"></span>
                            <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30" @click="move(i, -1)" :disabled="i === 0" :aria-label="'Move ' + blockNames[key] + ' up'">↑</button>
                            <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30" @click="move(i, 1)" :disabled="i === order.length - 1" :aria-label="'Move ' + blockNames[key] + ' down'">↓</button>
                        </li>
                    </template>
                </ul>
            </section>

            @unless ($observes)
                <section class="surface p-5">
                    <h2 class="text-sm font-semibold text-gray-900">Score columns</h2>
                    <p class="text-xs text-gray-500">Subject, total and grade always show.</p>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        @foreach ($columns as $key => $label)
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="columns[]" value="{{ $key }}" x-model="design.columns" class="rounded border-gray-300 text-indigo-600"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </section>
            @else
                <template x-for="c in design.columns"><input type="hidden" name="columns[]" :value="c"></template>
            @endunless

            <section class="surface p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-900">Signatures</h2>
                    <button type="button" class="text-sm text-indigo-700" x-show="design.signatures.length < 3" @click="design.signatures.push({ role: '', name: '', image: null }); refresh()">+ Add</button>
                </div>
                <template x-for="(sig, i) in design.signatures" :key="i">
                    <div class="rounded-lg border border-gray-200 p-3 space-y-2">
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" :name="`signatures[${i}][role]`" x-model="sig.role" class="input" placeholder="Role, e.g. Principal" maxlength="40" aria-label="Signature role">
                            <input type="text" :name="`signatures[${i}][name]`" x-model="sig.name" class="input" placeholder="Name (optional)" maxlength="60" aria-label="Name under the signature">
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600">
                            <label class="inline-flex items-center gap-2">Signature image <input type="file" :name="`signatures[${i}][file]`" accept="image/png,image/jpeg" class="text-xs"></label>
                            <label class="inline-flex items-center gap-1" x-show="sig.image"><input type="checkbox" :name="`signatures[${i}][remove_image]`" value="1" class="rounded border-gray-300"> Remove saved image</label>
                            <button type="button" class="ml-auto text-red-600" @click="design.signatures.splice(i, 1); refresh()">Remove</button>
                        </div>
                    </div>
                </template>
                <p class="text-xs text-gray-500">A PNG with a transparent background looks best. New images show in the preview once saved.</p>
            </section>

            <section class="surface p-5">
                <label class="block text-sm">
                    <span class="text-gray-700">Footer note</span>
                    <input type="text" name="footer" x-model="design.footer" maxlength="200" class="input mt-1 w-full" placeholder="e.g. Motto, or “Resumption: 8 a.m. sharp”">
                </label>
            </section>

            <div class="flex flex-wrap items-center gap-3">
                <x-primary-button>Save design</x-primary-button>
                <button type="button" class="btn btn-secondary" @click="pdf()">Open sample PDF</button>
                <a href="{{ route('setup.sections') }}" class="text-sm text-gray-600 hover:text-gray-900">Back to sections</a>
            </div>
        </form>

        <div class="lg:sticky lg:top-20 self-start">
            <div class="surface overflow-hidden">
                <div class="flex items-center justify-between border-b border-gray-100 px-4 py-2 text-xs text-gray-500">
                    <span>Live preview · sample data</span>
                    <span x-show="loading" class="text-indigo-600">Updating…</span>
                </div>
                <iframe name="report-preview" title="Report card preview" class="h-[78vh] w-full bg-gray-200" @load="loading = false"></iframe>
            </div>
        </div>
    </div>

    <script nonce="{{ Vite::cspNonce() }}">
        function reportDesigner(cfg) {
            const all = Object.keys(cfg.blockNames);
            return {
                design: cfg.design,
                presets: cfg.presets,
                blockNames: cfg.blockNames,
                order: [...cfg.design.blocks, ...all.filter(k => !cfg.design.blocks.includes(k))],
                loading: false,
                timer: null,
                applyPreset(key) {
                    const p = this.presets[key];
                    Object.assign(this.design, { accent: p.accent, logo: p.logo, style: p.style, blocks: [...p.blocks], columns: [...p.columns] });
                    this.order = [...p.blocks, ...all.filter(k => !p.blocks.includes(k))];
                    this.refresh();
                },
                toggle(key, on) {
                    this.design.blocks = on ? this.order.filter(k => k === key || this.design.blocks.includes(k)) : this.design.blocks.filter(k => k !== key);
                    this.refresh();
                },
                move(i, by) {
                    const j = i + by;
                    [this.order[i], this.order[j]] = [this.order[j], this.order[i]];
                    this.design.blocks = this.order.filter(k => this.design.blocks.includes(k));
                    this.refresh();
                },
                send(target, extra = {}) {
                    const form = this.$refs.form;
                    const method = form.querySelector('[name=_method]');
                    const files = [...form.querySelectorAll('input[type=file]')];
                    const added = Object.entries(extra).map(([name, value]) => {
                        const input = Object.assign(document.createElement('input'), { type: 'hidden', name, value });
                        form.appendChild(input);
                        return input;
                    });
                    const saved = { action: form.action, target: form.target };
                    method.disabled = true;
                    files.forEach(f => f.disabled = true);
                    form.action = cfg.previewUrl;
                    form.target = target;
                    form.submit();
                    Object.assign(form, saved);
                    method.disabled = false;
                    files.forEach(f => f.disabled = false);
                    added.forEach(input => input.remove());
                },
                refresh(delay = 350) {
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => this.$nextTick(() => { this.loading = true; this.send('report-preview'); }), delay);
                },
                pdf() { this.send('_blank', { format: 'pdf' }); },
            };
        }
    </script>
</x-page>
