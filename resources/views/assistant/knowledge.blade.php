<x-page title="Knowledge base" width="max-w-6xl">
    @include('assistant._nav')
    <p class="text-sm text-gray-600">The assistant answers parents only from published, unexpired items and documents here, plus live fees, results and attendance. Drafts are never shown to parents.
        <a href="{{ route('assistant.knowledge', ['refresh' => 1]) }}" class="text-indigo-700 underline">Refresh the items the system fills in</a> (term dates, fee schedule, class teachers, contacts).</p>

    <x-card id="gaps" title="Questions it could not answer this week ({{ $gaps->count() }})" subtitle="Write the answer once and the assistant will use it from now on.">
        @forelse ($gaps as $g)
            <div class="flex items-start justify-between gap-3 border-b border-gray-100 py-2 text-sm last:border-0">
                <p>“{{ Str::limit($g->question, 200) }}” <span class="text-xs text-gray-500">{{ $g->created_at->diffForHumans() }}</span></p>
                <div class="flex shrink-0 gap-2">
                    <x-button-link href="{{ route('assistant.knowledge', ['gap' => $g->id]) }}#item-form">Answer</x-button-link>
                    <form method="POST" action="{{ route('assistant.gaps.dismiss', $g) }}">@csrf<x-secondary-button type="submit">Dismiss</x-secondary-button></form>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500">None this week.</p>
        @endforelse
        @if ($olderGaps)<p class="mt-2 text-xs text-gray-500">{{ $olderGaps }} older open questions.</p>@endif
    </x-card>

    <x-card id="item-form" :title="$edit ? 'Edit item' : 'Add an item'">
        <form method="POST" action="{{ $edit ? route('assistant.knowledge.update', $edit) : route('assistant.knowledge.store') }}" class="grid gap-3 sm:grid-cols-2">
            @csrf @if ($edit) @method('PUT') @endif
            @if ($fromGap)<input type="hidden" name="gap_id" value="{{ $fromGap->id }}">@endif
            <x-select name="category" label="Category" :options="\App\Models\KnowledgeItem::CATEGORIES" :value="$edit?->category ?? ($fromGap ? 'faq' : null)" />
            <x-field name="title" label="Title or question" :value="$edit?->title ?? ($fromGap ? Str::limit($fromGap->question, 150, '') : null)" />
            <x-field name="body" label="Answer" type="textarea" class="sm:col-span-2" :value="$edit?->body" rows="5" />
            <x-select name="status" label="Status" :options="['published' => 'Published (used by the assistant)', 'draft' => 'Draft (not used)']" :value="$edit?->status ?? 'published'" />
            <x-field name="expires_on" label="Stop using after (optional)" type="date" :value="$edit?->expires_on?->toDateString()" help="For circulars and one-term notices." />
            <div class="sm:col-span-2"><x-primary-button>{{ $edit ? 'Save changes' : 'Add to knowledge base' }}</x-primary-button></div>
        </form>
    </x-card>

    <x-table :headers="['Item', 'Category', 'Status', 'Owner / reviewed', '']">
        @forelse ($items as $i)
            <tr>
                <td class="p-3"><span class="font-medium">{{ $i->title }}</span><span class="block text-xs text-gray-600">{{ Str::limit($i->body, 120) }}</span></td>
                <td class="p-3">{{ \App\Models\KnowledgeItem::CATEGORIES[$i->category] ?? $i->category }}</td>
                <td class="p-3">@if (! $i->isUsable() && $i->status === 'published')<span class="text-red-700">Expired</span>@else{{ ucfirst($i->status) }}@endif
                    @if ($i->source === 'system')<span class="block text-xs text-gray-500">Filled in by the system</span>@endif</td>
                <td class="p-3 text-gray-600">{{ $i->owner?->name ?? '–' }}<span class="block text-xs">{{ $i->reviewed_on?->format('j M Y') }}{{ $i->expires_on ? ' · until '.$i->expires_on->format('j M Y') : '' }}</span></td>
                <td class="p-3 text-right">@if ($i->source !== 'system')
                    <a href="{{ route('assistant.knowledge', ['edit' => $i->ulid]) }}#item-form" class="text-indigo-700 underline">Edit</a>
                    <form method="POST" action="{{ route('assistant.knowledge.destroy', $i) }}" class="inline" onsubmit="return confirm('Delete this item?')">@csrf @method('DELETE')<button class="ml-2 text-red-700 underline">Delete</button></form>
                @endif</td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No items yet. Start with term dates, fees, bank details and the questions parents ask most.</td></tr>
        @endforelse
    </x-table>

    <x-card title="Documents" subtitle="Handbook, prospectus, circulars and newsletters (PDF, Word or text). They are split into passages the assistant can search.">
        <form method="POST" action="{{ route('assistant.documents.store') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <x-field name="title" label="Title" />
            <div><x-input-label for="file" value="File" /><input id="file" type="file" name="file" accept=".pdf,.docx,.txt,.md" class="mt-1 text-sm" required><x-input-error :messages="$errors->get('file')" class="mt-1" /></div>
            <x-field name="expires_on" label="Stop using after (optional)" type="date" />
            <div class="sm:col-span-3"><x-primary-button>Upload</x-primary-button></div>
        </form>
        <ul class="mt-4 divide-y divide-gray-100 text-sm">
            @foreach ($documents as $d)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ $d->title }} <span class="text-xs text-gray-500">{{ $d->original_name }} · {{ $d->chunk_count }} passages · {{ ucfirst($d->status) }}{{ $d->expires_on ? ' · until '.$d->expires_on->format('j M Y') : '' }}</span></span>
                    <span class="flex gap-2">
                        <form method="POST" action="{{ route('assistant.documents.publish', $d) }}">@csrf<input type="hidden" name="status" value="{{ $d->status === 'published' ? 'draft' : 'published' }}"><x-secondary-button type="submit">{{ $d->status === 'published' ? 'Unpublish' : 'Publish' }}</x-secondary-button></form>
                        <form method="POST" action="{{ route('assistant.documents.destroy', $d) }}" onsubmit="return confirm('Delete this document?')">@csrf @method('DELETE')<x-danger-button>Delete</x-danger-button></form>
                    </span>
                </li>
            @endforeach
        </ul>
    </x-card>
</x-page>
