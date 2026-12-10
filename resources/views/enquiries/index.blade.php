@php
    $tz = config('figureedu.timezone');
    $tone = ['new' => 'bg-sky-500', 'contacted' => 'bg-indigo-500', 'visited' => 'bg-violet-500', 'applied' => 'bg-amber-500', 'enrolled' => 'bg-emerald-500', 'lost' => 'bg-gray-400'];
@endphp
<x-page title="Enquiries" width="max-w-[96rem]">
    <x-slot name="actions">
        <div class="flex flex-wrap gap-2">
            <x-button-link :href="route('enquire.create')" target="_blank">Public form</x-button-link>
            <x-button-link :href="route('enquiries.export')">Export CSV</x-button-link>
        </div>
    </x-slot>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <x-card><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Open enquiries</p><p class="mt-1 text-2xl font-semibold">{{ $stats['open'] }}</p></x-card>
        <x-card><p class="text-xs font-medium uppercase tracking-wide text-gray-500">New this month</p><p class="mt-1 text-2xl font-semibold">{{ $stats['this_month'] }}</p></x-card>
        <x-card><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Enrolled this month</p><p class="mt-1 text-2xl font-semibold text-emerald-700">{{ $stats['enrolled_this_month'] }}</p></x-card>
        <x-card><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Conversion</p><p class="mt-1 text-2xl font-semibold">{{ $stats['conversion'] === null ? '—' : $stats['conversion'].'%' }}</p><p class="text-xs text-gray-500">of closed enquiries</p></x-card>
        <x-card><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Follow-ups due</p><p class="mt-1 text-2xl font-semibold {{ $stats['due'] ? 'text-amber-700' : '' }}">{{ $stats['due'] }}</p><p class="text-xs text-gray-500">sent automatically at 10:30am</p></x-card>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="view" value="{{ $view }}">
            <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Name or phone" />
            <x-select name="source" label="Source" :options="\App\Models\Enquiry::SOURCES" :value="$filters['source'] ?? ''" placeholder="All sources" />
            <x-select name="class" label="Class" :options="$classes" :value="$filters['class'] ?? ''" placeholder="All classes" />
            <x-secondary-button type="submit">Filter</x-secondary-button>
        </form>
        <div class="flex items-center gap-2">
            <div class="inline-flex rounded-md border border-gray-200 bg-white p-0.5 text-sm" role="tablist">
                <a href="{{ request()->fullUrlWithQuery(['view' => 'board', 'page' => null]) }}" @class(['rounded px-3 py-1.5', 'bg-gray-900 text-white' => $view === 'board', 'text-gray-600' => $view !== 'board'])>Board</a>
                <a href="{{ request()->fullUrlWithQuery(['view' => 'list']) }}" @class(['rounded px-3 py-1.5', 'bg-gray-900 text-white' => $view === 'list', 'text-gray-600' => $view !== 'list'])>List</a>
            </div>
            <x-primary-button type="button" x-data x-on:click="$dispatch('open-modal', 'new-enquiry')">New enquiry</x-primary-button>
        </div>
    </div>

    @if ($view === 'board')
        <div class="overflow-x-auto pb-2" x-data="enquiryBoard('{{ csrf_token() }}')">
            <p x-show="error" x-text="error" x-cloak class="mb-2 rounded-md bg-red-50 p-2 text-sm text-red-800"></p>
            <div class="grid min-w-[72rem] grid-cols-6 gap-3">
                @foreach (\App\Models\Enquiry::STAGES as $stage => $label)
                    @php($cards = $enquiries->where('stage', $stage))
                    <section class="flex min-h-[20rem] flex-col rounded-xl bg-gray-100/80 p-2"
                        x-on:dragover.prevent="over = '{{ $stage }}'" x-on:dragleave="over = null" x-on:drop.prevent="drop('{{ $stage }}', $event)"
                        :class="over === '{{ $stage }}' ? 'ring-2 ring-indigo-400' : ''" aria-label="{{ $label }}">
                        <header class="flex items-center justify-between px-1.5 pb-2 pt-1">
                            <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-800"><span class="h-2 w-2 rounded-full {{ $tone[$stage] }}"></span>{{ $label }}</h2>
                            <span class="rounded-full bg-white px-2 text-xs font-medium text-gray-600" data-count="{{ $stage }}">{{ $cards->count() }}</span>
                        </header>
                        <div class="flex flex-1 flex-col gap-2" data-column="{{ $stage }}">
                            @foreach ($cards as $e)
                                <a href="{{ route('enquiries.show', $e) }}" draggable="true" data-url="{{ route('enquiries.act', $e) }}"
                                    x-on:dragstart="drag($event)" class="block rounded-lg border border-gray-200 bg-white p-3 text-sm shadow-sm transition hover:border-indigo-300 hover:shadow">
                                    <p class="font-medium text-gray-900">{{ $e->parent_name }}</p>
                                    <p class="text-xs text-gray-500">{{ $e->child_name ?: 'Child not named' }}{{ $e->schoolClass ? ' · '.$e->schoolClass->name : '' }}</p>
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-gray-700">{{ \App\Models\Enquiry::SOURCES[$e->source] ?? $e->source }}</span>
                                        @if ($e->isOpen() && $e->next_follow_up_at)
                                            <span @class(['rounded px-1.5 py-0.5', 'bg-amber-100 text-amber-800' => $e->next_follow_up_at->isPast(), 'bg-indigo-50 text-indigo-700' => ! $e->next_follow_up_at->isPast()])>Next {{ $e->next_follow_up_at->isPast() ? 'today' : $e->next_follow_up_at->timezone($tz)->format('j M') }}</span>
                                        @endif
                                        @if ($e->follow_ups_sent)<span class="text-gray-500">{{ $e->follow_ups_sent }} sent</span>@endif
                                    </div>
                                    <p class="mt-1.5 text-[11px] text-gray-400">{{ $e->created_at->diffForHumans() }}</p>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-gray-500">Drag a card to move it. Cards closed more than 60 days ago are in the list view.</p>
        </div>
        <script nonce="{{ Vite::cspNonce() }}">
            function enquiryBoard(token) {
                return {
                    over: null, dragged: null, error: '',
                    drag(e) { this.dragged = e.currentTarget; e.dataTransfer.effectAllowed = 'move'; },
                    async drop(stage, e) {
                        this.over = null;
                        const card = this.dragged; if (!card) return;
                        const from = card.parentElement, to = e.currentTarget.querySelector('[data-column]');
                        if (from === to) return;
                        let reason = null;
                        if (stage === 'lost' && (reason = prompt('Why was this enquiry lost? (optional)')) === null) return;
                        to.prepend(card);
                        this.recount();
                        const res = await fetch(card.dataset.url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                            body: JSON.stringify({ action: 'stage', stage, reason }) }).catch(() => null);
                        if (!res || !res.ok) { from.prepend(card); this.recount(); this.error = 'Could not move the card. Check your connection and try again.'; }
                    },
                    recount() { document.querySelectorAll('[data-column]').forEach(c => { document.querySelector(`[data-count="${c.dataset.column}"]`).textContent = c.children.length; }); },
                };
            }
        </script>
    @else
        <x-table :headers="['Parent', 'Child', 'Source', 'Stage', 'Follow-ups', 'Enquired']">
            @forelse ($enquiries as $e)
                <tr>
                    <td class="p-3"><a class="font-medium text-indigo-700 hover:underline" href="{{ route('enquiries.show', $e) }}">{{ $e->parent_name }}</a><br><span class="text-xs text-gray-500">{{ \App\Support\Phone::local($e->phone) }}</span></td>
                    <td class="p-3">{{ $e->child_name ?: '—' }}<br><span class="text-xs text-gray-500">{{ $e->schoolClass?->name }}</span></td>
                    <td class="p-3">{{ \App\Models\Enquiry::SOURCES[$e->source] ?? $e->source }}</td>
                    <td class="p-3"><span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full {{ $tone[$e->stage] }}"></span>{{ \App\Models\Enquiry::STAGES[$e->stage] }}</span></td>
                    <td class="p-3">{{ $e->follow_ups_sent }} sent @if ($e->isOpen() && $e->next_follow_up_at)<br><span class="text-xs text-gray-500">next {{ $e->next_follow_up_at->timezone($tz)->format('j M') }}</span>@endif</td>
                    <td class="p-3">{{ $e->created_at->timezone($tz)->format('j M Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-6 text-center text-gray-500">No enquiries yet. Add walk-ins and calls with "New enquiry", and share the public form link.</td></tr>
            @endforelse
        </x-table>
        {{ $enquiries->links() }}
    @endif

    @if ($stats['by_source'])
        <x-card title="Where enquiries come from" subtitle="Enrolled out of all enquiries, by source.">
            <div class="space-y-2">
                @foreach (collect($stats['by_source'])->sortByDesc('total') as $source => $row)
                    <div class="grid grid-cols-[10rem_1fr_5rem] items-center gap-3 text-sm">
                        <span>{{ \App\Models\Enquiry::SOURCES[$source] ?? $source }}</span>
                        <span class="relative h-2.5 overflow-hidden rounded-full bg-gray-100">
                            <span class="absolute inset-y-0 left-0 rounded-full bg-indigo-200" style="width: {{ round($row['total'] / max(1, collect($stats['by_source'])->max('total')) * 100) }}%"></span>
                            <span class="absolute inset-y-0 left-0 rounded-full bg-emerald-500" style="width: {{ round($row['enrolled'] / max(1, collect($stats['by_source'])->max('total')) * 100) }}%"></span>
                        </span>
                        <span class="text-right tabular-nums text-gray-600">{{ $row['enrolled'] }} / {{ $row['total'] }}</span>
                    </div>
                @endforeach
            </div>
        </x-card>
    @endif

    <details class="rounded-lg bg-white p-4 shadow-sm">
        <summary class="cursor-pointer text-sm font-medium text-gray-800">Automatic follow-up settings</summary>
        @php($set = (array) $currentSchool->setting('enquiries'))
        <p class="mt-2 text-sm text-gray-600">Each new enquiry gets: a thank-you straight away, an invitation to visit after 3 days, the application link after a week, a "spaces are filling" note after two weeks, then a friendly check-in every few weeks until they apply, enrol, reply STOP or you mark them lost. Edit the wording in Messages → Templates.</p>
        <form method="POST" action="{{ route('enquiries.settings') }}" class="mt-3 flex flex-wrap items-end gap-4">@csrf @method('PUT')
            <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="auto_follow_up" value="1" @checked($set['auto_follow_up'] ?? true) class="rounded border-gray-300"> Send follow-ups automatically</label>
            <x-field name="then_every_days" label="Then check in every (days)" type="number" min="0" max="90" :value="$set['then_every_days'] ?? 30" />
            <x-field name="max_messages" label="Stop after (messages)" type="number" min="1" max="20" :value="$set['max_messages'] ?? 8" />
            <x-primary-button>Save</x-primary-button>
        </form>
    </details>

    <x-modal name="new-enquiry" :show="$errors->isNotEmpty()" focusable>
        <form method="POST" action="{{ route('enquiries.store') }}" class="space-y-3 p-6">@csrf
            <h2 class="text-lg font-semibold">New enquiry</h2>
            <p class="text-sm text-gray-600">For walk-ins, calls and referrals. Parents can also fill the public form themselves.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-field name="parent_name" label="Parent's name" required />
                <x-field name="phone" label="Phone" type="tel" required />
                <x-field name="child_name" label="Child's name" />
                <x-select name="school_class_id" label="Class of interest" :options="$classes" placeholder="Not sure yet" />
                <x-select name="source" label="How they reached us" :options="\App\Models\Enquiry::SOURCES" value="walk_in" />
                <x-field name="email" label="Email" type="email" />
            </div>
            <x-field name="notes" label="Notes" type="textarea" placeholder="e.g. Moving from Lagos in January; asked about the school bus." />
            <label class="inline-flex items-center gap-2 text-sm"><input type="hidden" name="auto_follow_up" value="0"><input type="checkbox" name="auto_follow_up" value="1" checked class="rounded border-gray-300"> Send the thank-you and follow-up messages</label>
            <div class="flex justify-end gap-2"><x-secondary-button type="button" x-on:click="$dispatch('close')">Cancel</x-secondary-button><x-primary-button>Save enquiry</x-primary-button></div>
        </form>
    </x-modal>
</x-page>
