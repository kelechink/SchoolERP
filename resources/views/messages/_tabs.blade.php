<nav class="flex flex-wrap gap-2 text-sm">
    @foreach (array_filter([['Sent messages', route('messages.index'), 'messages.index', true], ['New broadcast', route('messages.compose'), 'messages.compose', auth()->user()->can('messages.send')], ['Message wording', route('messages.templates'), 'messages.templates', auth()->user()->can('messages.send')], ['WhatsApp number', route('whatsapp.show'), 'whatsapp.*', auth()->user()->can('school.settings')]], fn ($t) => $t[3]) as [$l, $u, $p])
        <a href="{{ $u }}" @class(['px-3 py-1.5 rounded-md', 'bg-indigo-700 text-white' => request()->routeIs($p), 'bg-white text-gray-700' => ! request()->routeIs($p)])>{{ $l }}</a>
    @endforeach
</nav>
