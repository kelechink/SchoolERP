<x-page title="Sessions and terms" width="max-w-4xl">
    @foreach ($sessions as $session)
        <x-card :title="$session->name.($session->is_current ? ' (current)' : '')">
            <div class="space-y-4">
                @foreach ($session->terms as $term)
                    <form method="POST" action="{{ route('setup.terms.update', $term) }}" class="grid gap-3 sm:grid-cols-5 items-end border-b border-gray-100 pb-4">
                        @csrf @method('PUT')
                        <x-field name="name" label="Term" :value="$term->name" :id="'name-'.$term->ulid" />
                        <x-field name="starts_on" label="Starts" type="date" :value="$term->starts_on?->toDateString()" :id="'starts-'.$term->ulid" />
                        <x-field name="ends_on" label="Ends" type="date" :value="$term->ends_on?->toDateString()" :id="'ends-'.$term->ulid" />
                        <x-field name="next_term_starts_on" label="Next term begins" type="date" :value="$term->next_term_starts_on?->toDateString()" :id="'next-'.$term->ulid" />
                        <div class="flex gap-2">
                            <x-secondary-button type="submit">Save</x-secondary-button>
                            @if ($term->is_current)
                                <span class="self-center text-xs font-semibold text-green-700">Current</span>
                            @endif
                        </div>
                    </form>
                    @unless ($term->is_current)
                        <form method="POST" action="{{ route('setup.terms.current', $term) }}" class="-mt-2">
                            @csrf
                            <button class="text-xs text-indigo-700 hover:underline">Make {{ $term->name }} the current term</button>
                        </form>
                    @endunless
                @endforeach
            </div>
        </x-card>
    @endforeach

    <x-card title="Add a session">
        <form method="POST" action="{{ route('setup.sessions.store') }}" class="flex items-end gap-3">
            @csrf
            <x-field name="start_year" label="Starts in (year)" type="number" :value="now()->year" />
            <x-primary-button>Add</x-primary-button>
        </form>
    </x-card>
</x-page>
