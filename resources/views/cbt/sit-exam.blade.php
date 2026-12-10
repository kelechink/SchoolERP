<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $attempt->test->title }} · {{ $currentSchool->name }}</title>
    <style>{!! \App\Support\Brand::css($currentSchool->primary_colour, $currentSchool->secondary_colour) !!}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-gray-100 font-sans text-gray-900 antialiased">
<div x-data="cbtExam({ items: @js($items), seconds: {{ (int) $secondsLeft }}, answerUrl: @js(route('cbt.sit.answer')) })" class="mx-auto max-w-3xl p-4 pb-28">
    <header class="sticky top-0 z-10 -mx-4 mb-4 flex items-center justify-between gap-3 bg-indigo-800 px-4 py-3 text-white shadow">
        <div class="min-w-0"><p class="truncate text-sm font-semibold">{{ $attempt->test->title }}</p><p class="truncate text-xs opacity-80">{{ $attempt->student->fullName() }} · {{ $attempt->student->admission_no }}</p></div>
        <div class="text-right"><p class="font-mono text-2xl font-bold" :class="seconds < 120 ? 'text-amber-300' : ''" x-text="clock()" role="timer" aria-live="off"></p>
            <p class="text-xs opacity-80"><span x-text="answered()"></span> of {{ $items->count() }} answered</p></div>
    </header>

    <p x-show="error" x-text="error" class="mb-3 rounded-md bg-red-50 p-3 text-sm text-red-800" role="alert"></p>

    <template x-for="(q, i) in items" :key="q.id">
        <section x-show="i === current" class="rounded-lg bg-white p-5 shadow-sm">
            <p class="text-xs text-gray-500">Question <span x-text="i + 1"></span> of {{ $items->count() }}</p>
            <p class="mt-2 whitespace-pre-line text-lg" x-text="q.body"></p>
            <div class="mt-4 space-y-2" role="radiogroup">
                <template x-for="(opt, j) in q.options" :key="j">
                    <label class="flex cursor-pointer items-start gap-3 rounded-md border p-3" :class="q.chosen === j ? 'border-indigo-600 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50'">
                        <input type="radio" class="mt-1" :name="'q' + q.id" :value="j" :checked="q.chosen === j" x-on:change="choose(q, j)">
                        <span><span class="font-semibold" x-text="String.fromCharCode(65 + j) + '.'"></span> <span x-text="opt"></span></span>
                    </label>
                </template>
            </div>
            <p class="mt-2 h-4 text-xs text-gray-500" x-text="q.saving ? 'Saving…' : (q.chosen !== null ? 'Saved' : '')"></p>
        </section>
    </template>

    <nav class="mt-4 flex flex-wrap gap-1.5" aria-label="Questions">
        <template x-for="(q, i) in items" :key="'n' + q.id">
            <button type="button" class="h-9 w-9 rounded-md text-sm" x-on:click="current = i"
                :class="i === current ? 'ring-2 ring-indigo-600 ' + (q.chosen !== null ? 'bg-indigo-700 text-white' : 'bg-white') : (q.chosen !== null ? 'bg-indigo-700 text-white' : 'bg-white text-gray-700 shadow-sm')" x-text="i + 1"></button>
        </template>
    </nav>

    <footer class="fixed inset-x-0 bottom-0 border-t bg-white p-3">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3">
            <x-secondary-button x-on:click="current = Math.max(0, current - 1)" x-bind:disabled="current === 0">Previous</x-secondary-button>
            <form method="POST" action="{{ route('cbt.sit.submit') }}" x-ref="submit" x-on:submit="if (!timeUp && !confirm(unanswered() ? unanswered() + ' question(s) are unanswered. Submit anyway?' : 'Submit your answers? You cannot change them afterwards.')) $event.preventDefault()">@csrf
                <x-danger-button>Submit</x-danger-button>
            </form>
            <x-primary-button type="button" x-on:click="current = Math.min(items.length - 1, current + 1)" x-bind:disabled="current === items.length - 1">Next</x-primary-button>
        </div>
    </footer>
</div>
<script nonce="{{ Vite::cspNonce() }}">
    function cbtExam({ items, seconds, answerUrl }) {
        return {
            items: items.map(q => ({ ...q, saving: false })), seconds, current: 0, error: '', timeUp: false,
            init() {
                const end = Date.now() + this.seconds * 1000;
                const tick = setInterval(() => {
                    this.seconds = Math.max(0, Math.round((end - Date.now()) / 1000));
                    if (this.seconds === 0) { clearInterval(tick); this.timeUp = true; this.$refs.submit.submit(); }
                }, 500);
            },
            clock() { const m = Math.floor(this.seconds / 60), s = this.seconds % 60; return m + ':' + String(s).padStart(2, '0'); },
            answered() { return this.items.filter(q => q.chosen !== null).length; },
            unanswered() { return this.items.length - this.answered(); },
            async choose(q, j) {
                q.chosen = j; q.saving = true; this.error = '';
                for (let tryNo = 0; tryNo < 3; tryNo++) {
                    try {
                        const r = await fetch(answerUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ question: q.id, choice: j }) });
                        const body = await r.json();
                        if (!r.ok) { this.error = body.message || 'Could not save.'; if (body.submitted) location.reload(); break; }
                        q.saving = false; return;
                    } catch (e) { this.error = 'Connection lost. Retrying…'; await new Promise(res => setTimeout(res, 1500)); }
                }
                q.saving = false;
            },
        };
    }
</script>
@livewireScripts
</body>
</html>
