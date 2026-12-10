{{-- One study chat, for the student, staff and parents. $staff shows the safety marks. --}}
<ol class="space-y-3">
    @foreach ($messages as $m)
        <li @class(['flex', 'justify-end' => $m->role === 'student']) @if ($loop->last) id="latest" @endif>
            @if ($m->role === 'notice')
                <p class="mx-auto rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-600">{{ $m->body }}</p>
            @else
                <div @class([
                    'max-w-[85%] rounded-2xl px-4 py-2.5 text-sm leading-relaxed',
                    'bg-indigo-600 text-white rounded-br-md' => $m->role === 'student',
                    'bg-white text-gray-800 ring-1 ring-gray-200 rounded-bl-md' => $m->role === 'helper',
                    'ring-2 ring-red-400' => ($staff ?? false) && in_array($m->screen, ['urgent', 'blocked', 'concern', 'held', 'reported']),
                ])>
                    {!! \App\Support\SafeText::render($m->body) !!}
                    @if ($staff ?? false)
                        <div class="mt-1 text-[11px] {{ $m->role === 'student' ? 'text-indigo-100' : 'text-gray-400' }}">
                            {{ $m->created_at?->timezone(config('figureedu.timezone'))->format('j M, g:ia') }}
                            @if ($m->screen) · <b>{{ ['urgent' => 'urgent: not sent to AI', 'blocked' => 'blocked: not sent to AI', 'concern' => 'flagged for follow-up', 'personal' => 'contact details removed before sending', 'held' => 'AI reply held back', 'reported' => 'reported by the pupil'][$m->screen] ?? $m->screen }}</b>@endif
                            @if ($m->role === 'helper' && $m->model) · {{ $m->model === 'safety' ? 'safety reply' : $m->model }}@endif
                        </div>
                    @endif
                    @if (($reportTo ?? null) && $m->role === 'helper' && $m->model !== 'safety')
                        @if ($m->screen === 'reported')
                            <p class="mt-2 text-xs text-gray-500">You reported this answer. A teacher will look at it.</p>
                        @elseif ($m->screen !== 'held')
                            <details class="mt-2 text-xs text-gray-500">
                                <summary class="cursor-pointer hover:text-gray-700">Report this answer</summary>
                                <form method="POST" action="{{ $reportTo }}" class="mt-2 space-y-1.5">
                                    @csrf
                                    <input type="hidden" name="message" value="{{ $m->id }}">
                                    @foreach (\App\Services\Study\StudyHelper::REPORT_REASONS as $value => $label)
                                        <label class="flex items-center gap-2"><input type="radio" name="reason" value="{{ $value }}" required> {{ $label }}</label>
                                    @endforeach
                                    <input type="text" name="note" maxlength="250" class="input w-full text-xs" placeholder="Anything else? (optional)" aria-label="Anything else">
                                    <button class="btn btn-secondary text-xs">Send to my teacher</button>
                                </form>
                            </details>
                        @endif
                    @endif
                </div>
            @endif
        </li>
    @endforeach
</ol>
