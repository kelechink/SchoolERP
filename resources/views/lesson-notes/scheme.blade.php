@php($byWeek = $scheme->weeks->keyBy('week'))
<x-page :title="$scheme->schoolClass->name.' '.$scheme->subject->name.': scheme of work'" width="max-w-5xl">
    @include('lesson-notes._tabs')
    <p class="text-sm text-gray-600">{{ $scheme->term->name }} · {{ $scheme->staff->fullName() }} · <span class="font-medium">{{ \App\Models\SchemeOfWork::STATUSES[$scheme->status] }}</span>
        @if ($scheme->reviewer) · reviewed by {{ $scheme->reviewer->name }} on {{ $scheme->reviewed_at->format('j M') }}@endif</p>
    @if ($scheme->review_note)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-900">Comment: {{ $scheme->review_note }}</p>
    @endif

    @if ($isAuthor && $scheme->isEditable())
        <form method="POST" action="{{ route('schemes.update', $scheme) }}" class="space-y-4">@csrf @method('PUT')
            <x-input-error :messages="$errors->get('weeks')" />
            @for ($w = 1; $w <= $weeks; $w++)
                @php($row = $byWeek->get($w))
                <div class="grid gap-3 rounded-lg bg-white p-4 shadow-sm sm:grid-cols-12">
                    <p class="font-semibold sm:col-span-1">Week {{ $w }}</p>
                    <x-field :name="'weeks['.$w.'][topic]'" :id="'w'.$w.'_topic'" label="Topic" :value="old('weeks.'.$w.'.topic', $row?->topic)" class="sm:col-span-4" placeholder="{{ $w === $weeks ? 'e.g. Revision and examination' : '' }}" />
                    <x-field :name="'weeks['.$w.'][objectives]'" :id="'w'.$w.'_obj'" label="Learning objectives" :value="old('weeks.'.$w.'.objectives', $row?->objectives)" class="sm:col-span-4" />
                    <x-field :name="'weeks['.$w.'][resources]'" :id="'w'.$w.'_res'" label="Materials" :value="old('weeks.'.$w.'.resources', $row?->resources)" class="sm:col-span-3" />
                </div>
            @endfor
            <div class="flex flex-wrap gap-3">
                <x-secondary-button type="submit" name="action" value="save">Save draft</x-secondary-button>
                <x-primary-button name="action" value="submit">Submit for approval</x-primary-button>
            </div>
        </form>
    @else
        <x-table :headers="['Week', 'Topic', 'Learning objectives', 'Materials']">
            @forelse ($scheme->weeks as $w)
                <tr><td class="p-3 font-medium">{{ $w->week }}</td><td class="p-3">{{ $w->topic }}</td><td class="p-3 whitespace-pre-line">{{ $w->objectives }}</td><td class="p-3">{{ $w->resources }}</td></tr>
            @empty
                <tr><td colspan="4" class="p-3 text-gray-500">No weeks planned.</td></tr>
            @endforelse
        </x-table>
    @endif

    @if ($canReview)
        <x-card title="Review">
            <form method="POST" action="{{ route('schemes.review', $scheme) }}" class="space-y-3">@csrf
                <x-field name="review_note" label="Comment (needed when returning)" type="textarea" />
                <div class="flex gap-2">
                    <button name="status" value="approved" class="rounded bg-green-600 px-4 py-2 text-sm text-white">Approve</button>
                    <button name="status" value="returned" class="rounded bg-amber-600 px-4 py-2 text-sm text-white">Return for changes</button>
                </div>
            </form>
        </x-card>
    @endif
</x-page>
