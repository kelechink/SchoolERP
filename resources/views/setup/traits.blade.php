<x-page title="Behaviour and skills" width="max-w-4xl">
    <p class="text-sm text-gray-600">What class teachers rate each term, from 1 to 5, and how it appears on report cards. One item per line, up to 15 in each group.</p>
    <form method="POST" action="{{ route('setup.traits.update') }}" class="space-y-6">@csrf @method('PUT')
        <div class="grid gap-6 md:grid-cols-2">
            @foreach ($lists as $domain => $items)
                <x-card>
                    <x-field :name="'headings['.$domain.']'" label="Heading" :value="$headings[$domain]" required />
                    <div class="mt-3">
                        <x-input-label :for="'lists_'.$domain" value="Items" />
                        <textarea id="lists_{{ $domain }}" name="lists[{{ $domain }}]" rows="10" class="input mt-1 block w-full">{{ old('lists.'.$domain, implode("\n", $items)) }}</textarea>
                        <x-input-error :messages="$errors->get('lists.'.$domain)" class="mt-1" />
                    </div>
                </x-card>
            @endforeach
        </div>
        <x-card title="Rating words">
            <div class="grid gap-3 sm:grid-cols-5">
                @foreach ($scale as $n => $label)<x-field :name="'scale['.$n.']'" :label="(string) $n" :value="$label" required />@endforeach
            </div>
        </x-card>
        <div class="flex gap-3"><x-primary-button>Save</x-primary-button></div>
    </form>
    <form method="POST" action="{{ route('setup.traits.update') }}" data-confirm="Go back to FigureEdu's standard list?">@csrf @method('PUT')
        <input type="hidden" name="reset" value="1"><x-secondary-button type="submit">Use the standard list</x-secondary-button>
    </form>
</x-page>
