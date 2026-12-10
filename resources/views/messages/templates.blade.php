<x-page title="Message wording" width="max-w-4xl">
    @include('messages._tabs')
    <p class="text-sm text-gray-600">Words in {curly brackets} are filled in when the message is sent. Clear a box to go back to the standard wording.</p>
    @foreach ($templates as $key => $t)
        <x-card :title="$t['name'].($t['custom'] ? ' (changed)' : '')">
            <form method="POST" action="{{ route('messages.templates.update', $key) }}" class="space-y-2">
                @csrf @method('PUT')
                <textarea name="body" rows="3" aria-label="{{ $t['name'] }}" class="w-full border-gray-300 rounded-md text-sm">{{ $t['current'] }}</textarea>
                <x-secondary-button type="submit">Save</x-secondary-button>
            </form>
        </x-card>
    @endforeach
    <x-card title="Numbers that replied STOP" subtitle="They get no reminders or broadcasts, only login codes.">
        <ul class="text-sm divide-y">
            @forelse ($optOuts as $o)
                <li class="py-2 flex justify-between">{{ \App\Support\Phone::local($o->phone) }} <span class="text-gray-500">{{ $o->created_at->format('j M Y') }}</span>
                    <form method="POST" action="{{ route('messages.optouts.destroy', $o) }}">@csrf @method('DELETE')<button class="underline text-xs">Opt back in (parent asked)</button></form></li>
            @empty
                <li class="py-2 text-gray-500">None.</li>
            @endforelse
        </ul>
    </x-card>
</x-page>
