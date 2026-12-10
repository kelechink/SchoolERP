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
                    'ring-2 ring-red-400' => ($staff ?? false) && in_array($m->screen, ['urgent', 'blocked', 'concern', 'held']),
                ])>
                    {!! \App\Support\SafeText::render($m->body) !!}
                    @if ($staff ?? false)
                        <div class="mt-1 text-[11px] {{ $m->role === 'student' ? 'text-indigo-100' : 'text-gray-400' }}">
                            {{ $m->created_at?->timezone(config('figureedu.timezone'))->format('j M, g:ia') }}
                            @if ($m->screen) · <b>{{ ['urgent' => 'urgent: not sent to AI', 'blocked' => 'blocked: not sent to AI', 'concern' => 'flagged for follow-up', 'personal' => 'contact details removed before sending', 'held' => 'AI reply held back'][$m->screen] ?? $m->screen }}</b>@endif
                            @if ($m->role === 'helper' && $m->model) · {{ $m->model === 'safety' ? 'safety reply' : $m->model }}@endif
                        </div>
                    @endif
                </div>
            @endif
        </li>
    @endforeach
</ol>
