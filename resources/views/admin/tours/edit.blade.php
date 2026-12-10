<x-page :title="'Edit tour: '.$tour->title" width="max-w-4xl">
    <x-card subtitle='Steps as JSON: [{"element": "[data-tour=...]" (optional), "title": "...", "text": {"en": "...", "pcm": "..."}}]'>
        <form method="POST" action="{{ route('admin.tours.update', $tour) }}" class="space-y-3">
            @csrf @method('PUT')
            <x-field name="title" label="Title" :value="$tour->title" />
            <div>
                <x-input-label for="steps" value="Steps" />
                <textarea id="steps" name="steps" rows="24" class="mt-1 block w-full font-mono text-xs border-gray-300 rounded-md shadow-sm">{{ old('steps', $json) }}</textarea>
                <x-input-error :messages="$errors->get('steps')" class="mt-1" />
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="rerun" value="1" class="rounded border-gray-300"> Show it again to everyone (the screen changed a lot)</label>
            <x-primary-button>Save</x-primary-button>
        </form>
    </x-card>
</x-page>
