<x-page title="Subjects" width="max-w-5xl">
    <x-card title="Add a subject">
        <form method="POST" action="{{ route('setup.subjects.store') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <x-field name="name" label="Name" />
            <x-field name="code" label="Code (optional)" />
            <x-primary-button>Add</x-primary-button>
        </form>
    </x-card>

    @foreach ($classes as $class)
        @php($selected = $class->subjects->pluck('id')->all())
        @php($optional = $class->subjects->filter(fn ($s) => $s->pivot->is_optional)->pluck('id')->all())
        <x-card :title="$class->name" :subtitle="count($selected).' subjects'">
            <details>
                <summary class="cursor-pointer text-sm text-indigo-700">Edit subjects</summary>
                <form method="POST" action="{{ route('setup.classes.subjects', $class) }}" class="mt-3">
                    @csrf @method('PUT')
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($subjects as $subject)
                            <div class="flex items-center gap-3 text-sm">
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" name="subjects[]" value="{{ $subject->id }}" class="rounded border-gray-300" @checked(in_array($subject->id, $selected))>
                                    {{ $subject->name }}
                                </label>
                                <label class="inline-flex items-center gap-1 text-xs text-gray-500">
                                    <input type="checkbox" name="optional[]" value="{{ $subject->id }}" class="rounded border-gray-300" @checked(in_array($subject->id, $optional))> elective
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3"><x-primary-button>Save {{ $class->name }}</x-primary-button></div>
                </form>
            </details>
        </x-card>
    @endforeach
</x-page>
