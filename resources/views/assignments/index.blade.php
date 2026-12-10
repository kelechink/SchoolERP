<x-page title="Assignments" width="max-w-5xl">
    @if ($teaching->isNotEmpty())
        <x-card title="Set an assignment">
            <form method="POST" action="{{ route('assignments.store') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-select name="pair" label="Class and subject" :options="$teaching->mapWithKeys(fn ($t) => [$t->classArm->ulid.'|'.$t->subject->ulid => $t->classArm->label().' · '.$t->subject->name])->all()" required />
                    <x-field name="due_on" label="Due date" type="date" />
                </div>
                <x-field name="title" label="Title" required />
                <x-field name="instructions" label="Instructions" type="textarea" />
                <div><x-input-label for="attachment" value="Attachment (PDF, Word or photo)" /><input id="attachment" type="file" name="attachment" class="mt-1 text-sm"><x-input-error :messages="$errors->get('attachment')" /></div>
                <label class="block text-sm"><input type="checkbox" name="notify" value="1" checked> Tell parents by WhatsApp/SMS</label>
                <x-primary-button>Post</x-primary-button>
            </form>
        </x-card>
    @endif
    <x-table :headers="['Class', 'Subject', 'Title', 'Due', 'Set by', '']">
        @forelse ($assignments as $a)
            <tr>
                <td class="p-3">{{ $a->classArm->label() }}</td>
                <td class="p-3">{{ $a->subject->name }}</td>
                <td class="p-3">{{ $a->title }}@if ($a->attachment_path)<br><a class="text-xs underline text-indigo-700" href="{{ route('assignments.attachment', $a) }}">{{ $a->attachment_name }}</a>@endif</td>
                <td class="p-3 whitespace-nowrap">{{ $a->due_on?->format('j M') ?? '—' }}</td>
                <td class="p-3">{{ $a->user?->name }}</td>
                <td class="p-3"><form method="POST" action="{{ route('assignments.destroy', $a) }}" onsubmit="return confirm('Remove?')">@csrf @method('DELETE')<button class="text-xs text-red-700 underline">Remove</button></form></td>
            </tr>
        @empty
            <tr><td colspan="6" class="p-3 text-gray-500">No assignments yet.</td></tr>
        @endforelse
    </x-table>
    {{ $assignments->links() }}
</x-page>
