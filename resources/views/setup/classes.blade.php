<x-page title="Classes and arms" width="max-w-5xl">
    @foreach ($sections as $section)
        <x-card :title="$section->name">
            <div class="divide-y divide-gray-100">
                @forelse ($section->classes as $class)
                    <div class="py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-medium">{{ $class->name }} @if ($class->is_final)<span class="text-xs text-gray-500">graduating class</span>@endif</p>
                            <form method="POST" action="{{ route('setup.arms.store', $class) }}" class="flex items-center gap-2">
                                @csrf
                                <input name="name" placeholder="New arm" class="w-28 border-gray-300 rounded-md text-sm" required>
                                <x-secondary-button type="submit">Add arm</x-secondary-button>
                            </form>
                        </div>
                        <ul class="mt-2 space-y-2">
                            @foreach ($class->arms as $arm)
                                <li class="flex flex-wrap items-center gap-2 text-sm">
                                    <span class="w-24 font-medium">{{ $arm->label() }}</span>
                                    <form method="POST" action="{{ route('setup.arms.update', $arm) }}" class="flex items-center gap-2">
                                        @csrf @method('PUT')
                                        <select name="class_teacher_id" class="border-gray-300 rounded-md text-sm" aria-label="Class teacher for {{ $arm->label() }}">
                                            <option value="">No class teacher</option>
                                            @foreach ($staff as $s)
                                                <option value="{{ $s->id }}" @selected($arm->class_teacher_id === $s->id)>{{ $s->fullName() }}</option>
                                            @endforeach
                                        </select>
                                        <x-secondary-button type="submit">Save</x-secondary-button>
                                    </form>
                                    <a href="{{ route('setup.arms.teachers', $arm) }}" class="text-indigo-700 hover:underline">Subject teachers</a>
                                    <form method="POST" action="{{ route('setup.arms.destroy', $arm) }}" onsubmit="return confirm('Remove {{ $arm->label() }}?')">
                                        @csrf @method('DELETE')
                                        <button class="text-red-600 hover:underline">Remove</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No classes yet.</p>
                @endforelse
            </div>
        </x-card>
    @endforeach

    <x-card title="Add a class">
        <form method="POST" action="{{ route('setup.classes.store') }}" class="grid gap-3 sm:grid-cols-4 items-end">
            @csrf
            <x-select name="section_id" label="Section" :options="$sections->pluck('name', 'id')" />
            <x-field name="name" label="Class name" />
            <x-field name="national_code" label="National CA code" help="e.g. JSS1; for the CA export" />
            <x-primary-button>Add class</x-primary-button>
        </form>
    </x-card>
</x-page>
