<x-page :title="'Subject teachers: '.$arm->label()" width="max-w-3xl">
    <x-card>
        <form method="POST" action="{{ route('setup.arms.teachers.update', $arm) }}" class="space-y-3">
            @csrf @method('PUT')
            @forelse ($arm->schoolClass->subjects as $subject)
                <div class="grid sm:grid-cols-2 items-center gap-2">
                    <label for="t-{{ $subject->id }}" class="text-sm">{{ $subject->name }}</label>
                    <select id="t-{{ $subject->id }}" name="teachers[{{ $subject->id }}]" class="border-gray-300 rounded-md text-sm">
                        <option value="">Not assigned</option>
                        @foreach ($staff as $s)
                            <option value="{{ $s->id }}" @selected(($assigned[$subject->id] ?? null) === $s->id)>{{ $s->fullName() }}</option>
                        @endforeach
                    </select>
                </div>
            @empty
                <p class="text-sm text-gray-500">This class has no subjects yet. Add them under Subjects.</p>
            @endforelse
            <x-primary-button>Save</x-primary-button>
        </form>
    </x-card>
</x-page>
