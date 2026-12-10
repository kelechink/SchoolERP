<x-page title="Safeguarding" width="max-w-6xl">
    <p class="text-sm text-gray-600">Alerts from the AI study helper and every student chat. Urgent alerts are also sent to you by email and WhatsApp the moment they happen. Opening a chat is recorded in the audit log. <a href="{{ route('study.class') }}" class="text-indigo-700 hover:underline">See what each class is asking</a>.</p>

    @unless ($available)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200">No AI provider suitable for children is connected, so students see "resting". Gemini and Grok are not used for students (their terms or data use); a Claude key is needed.</p>
    @endunless

    <section class="surface overflow-hidden">
        <div class="border-b border-gray-100 px-5 py-3"><h2 class="text-sm font-semibold text-gray-900">Needs following up ({{ $flags->count() }})</h2></div>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse ($flags as $f)
                <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <span class="flex items-center gap-2">
                        <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-red-600 text-white' => $f->severity === 'urgent', 'bg-amber-100 text-amber-800' => $f->severity !== 'urgent'])>{{ $f->severity === 'urgent' ? 'Urgent' : 'Concern' }}</span>
                        <b>{{ $f->student->fullName() }}</b>
                        <span class="text-gray-500">· {{ \App\Models\SafeguardingFlag::CATEGORIES[$f->category] ?? $f->category }} · {{ $f->created_at->diffForHumans() }}</span>
                    </span>
                    <a href="{{ route('safeguarding.show', $f) }}" class="btn btn-secondary text-xs">Open</a>
                </li>
            @empty
                <li class="px-5 py-6 text-center text-gray-500">Nothing waiting. Good.</li>
            @endforelse
        </ul>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="surface overflow-hidden">
            <div class="border-b border-gray-100 px-5 py-3"><h2 class="text-sm font-semibold text-gray-900">Recent study chats</h2><p class="text-xs text-gray-500">{{ $today }} questions asked today</p></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($chats as $c)
                    <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                        <a href="{{ route('safeguarding.chat', $c) }}" class="min-w-0 truncate hover:text-indigo-700"><b>{{ $c->student->fullName() }}</b> <span class="text-gray-500">· {{ $c->title }}</span></a>
                        <span class="shrink-0 text-xs text-gray-500">{{ $c->messages_count }} · {{ $c->last_message_at?->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-gray-500">No chats yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="surface p-5">
            <h2 class="text-sm font-semibold text-gray-900">Saved answers</h2>
            <p class="mt-1 text-sm text-gray-600">Common opening questions are answered from earlier answers for the same class, at no AI cost. Greetings and questions about the helper are answered from built-in text. Free answers today: <b>{{ $freeToday }}</b> · saved answers: <b>{{ $savedCount }}</b>. Remove any answer that is wrong or unsuitable.</p>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @forelse ($savedAnswers as $saved)
                    <li class="flex items-start justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <div class="font-medium text-gray-900">{{ $saved->question }} <span class="text-xs font-normal text-gray-500">· {{ $saved->level }} · reused {{ $saved->uses }} time{{ $saved->uses === 1 ? '' : 's' }}</span></div>
                            <div class="mt-0.5 line-clamp-2 text-gray-600">{{ \Illuminate\Support\Str::limit($saved->answer, 220) }}</div>
                        </div>
                        <form method="POST" action="{{ route('safeguarding.answers.forget', $saved) }}" data-confirm="Remove this saved answer?">@csrf @method('DELETE')<button class="shrink-0 text-xs text-red-600 hover:underline">Remove</button></form>
                    </li>
                @empty
                    <li class="py-2 text-gray-500">None yet. Answers are saved as pupils ask new questions.</li>
                @endforelse
            </ul>
        </section>

        <section class="surface p-5">
            <h2 class="text-sm font-semibold text-gray-900">Study helper settings</h2>
            <div class="mt-1 flex flex-wrap items-center gap-3 text-sm text-gray-600">
                <span>Parent consent: <b>{{ $consent['agreed'] }}</b> of {{ $consent['pupils'] }} pupils in the open classes.</span>
                @if ($canConfigure && $settings['enabled'] && $consent['agreed'] < $consent['pupils'])
                    <form method="POST" action="{{ route('safeguarding.ask-parents') }}" data-confirm="Send the consent form to parents who have not agreed yet?">@csrf<button class="text-indigo-700 hover:underline">Ask the other parents now</button></form>
                @endif
            </div>
            <p class="mt-1 text-sm text-gray-600">AI spent this month: <b>{{ \App\Support\Money::format($spentMonth) }}</b> of {{ \App\Support\Money::format($settings['monthly_budget_naira'] * 100) }}.</p>
            @if ($canConfigure)
                <form method="POST" action="{{ route('safeguarding.settings') }}" class="mt-3 space-y-4 text-sm">@csrf @method('PUT')
                    <label class="flex items-center gap-2"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled']) class="rounded border-gray-300 text-indigo-600"> <b>Turn on the study helper</b></label>
                    <fieldset>
                        <legend class="mb-1 font-medium text-gray-700">Classes that may use it</legend>
                        <div class="grid grid-cols-3 gap-1">
                            @foreach ($classes as $class)
                                <label class="flex items-center gap-2"><input type="checkbox" name="classes[]" value="{{ $class->id }}" @checked(in_array($class->id, array_map('intval', $settings['classes']))) class="rounded border-gray-300 text-indigo-600"> {{ $class->name }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <x-field name="daily_limit" type="number" label="Questions a day" :value="$settings['daily_limit']" />
                        <x-field name="from_hour" type="number" label="Open from (hour)" :value="$settings['from_hour']" />
                        <x-field name="to_hour" type="number" label="Until (hour)" :value="$settings['to_hour']" />
                        <x-field name="keep_days" type="number" label="Keep chats (days)" :value="$settings['keep_days']" />
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <x-field name="child_daily_naira" type="number" label="AI allowance per student per day (₦)" :value="$settings['child_daily_naira']" />
                        <x-field name="monthly_budget_naira" type="number" label="School AI budget per month (₦)" :value="$settings['monthly_budget_naira']" />
                    </div>
                    <p class="text-xs text-gray-500">A typical question costs about ₦0.50 with the low-cost Claude model. You are emailed at 80% of the monthly budget and when it runs out; students then see "resting until next month".</p>
                    <fieldset>
                        <legend class="mb-1 font-medium text-gray-700">Homework help</legend>
                        <label class="flex items-start gap-2"><input type="radio" name="homework_mode" value="coach" @checked($settings['homework_mode'] === 'coach') class="mt-0.5 border-gray-300 text-indigo-600"> <span><b>Coach only</b> (recommended): never writes the answer, essay or project. Works a similar example, then checks the pupil's own attempt.</span></label>
                        <label class="mt-1 flex items-start gap-2"><input type="radio" name="homework_mode" value="guided" @checked($settings['homework_mode'] === 'guided') class="mt-0.5 border-gray-300 text-indigo-600"> <span><b>Guided</b>: hints first, full working after the pupil has tried.</span></label>
                    </fieldset>
                    <label class="flex items-center gap-2"><input type="checkbox" name="parents_can_read" value="1" @checked($settings['parents_can_read']) class="rounded border-gray-300 text-indigo-600"> Parents can read their child's chats</label>
                    <p class="text-xs text-gray-500">Each child also needs a parent to switch it on in the parent app. Flagged chats are kept until they are followed up.</p>
                    <x-primary-button>Save</x-primary-button>
                </form>
            @else
                <p class="mt-2 text-sm text-gray-600">{{ $settings['enabled'] ? 'On' : 'Off' }} · {{ count($settings['classes']) }} classes · {{ $settings['daily_limit'] }} questions and ₦{{ $settings['child_daily_naira'] }} of AI a day per student, {{ $settings['from_hour'] }}:00–{{ $settings['to_hour'] }}:00. The proprietor changes these.</p>
            @endif
        </section>
    </div>

    @if ($reviewed->isNotEmpty())
        <section class="surface overflow-hidden">
            <div class="border-b border-gray-100 px-5 py-3"><h2 class="text-sm font-semibold text-gray-900">Followed up</h2></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($reviewed as $f)
                    <li class="px-5 py-2.5"><a href="{{ route('safeguarding.show', $f) }}" class="hover:text-indigo-700"><b>{{ $f->student->fullName() }}</b> · {{ \App\Models\SafeguardingFlag::CATEGORIES[$f->category] ?? $f->category }}</a> <span class="text-gray-500">· {{ $f->reviewer?->name }}, {{ $f->reviewed_at->format('j M') }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-page>
