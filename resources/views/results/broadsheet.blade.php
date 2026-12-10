<x-page :title="'Broadsheet: '.$arm->label()" width="max-w-full">
    <x-slot name="actions">
        <form method="GET" class="flex items-center gap-2">
            <label for="term" class="sr-only">Term</label>
            <select id="term" name="term" onchange="this.form.submit()" class="border-gray-300 rounded-md text-sm">
                @foreach ($terms as $t)<option value="{{ $t->ulid }}" @selected($t->id === $term->id)>{{ $t->label() }}</option>@endforeach
            </select>
        </form>
        <x-button-link variant="secondary" :href="route('results.export', [$arm, 'term' => $term->ulid])">Excel</x-button-link>
    </x-slot>

    <x-card>
        <div class="flex flex-wrap items-center gap-3">
            <span class="text-sm">Status: <strong>{{ ucfirst($publication->status) }}</strong>
                @if ($publication->computed_at) · computed {{ $publication->computed_at->diffForHumans() }} @endif
            </span>
            @unless ($publication->isPublished())
                <form method="POST" action="{{ route('results.compute', [$arm, 'term' => $term->ulid]) }}">@csrf<x-secondary-button type="submit">Recompute</x-secondary-button></form>
                @can('results.approve')
                    @if ($publication->status === 'draft')
                        <form method="POST" action="{{ route('results.approve', [$arm, 'term' => $term->ulid]) }}">@csrf<x-primary-button>Approve</x-primary-button></form>
                    @else
                        <form method="POST" action="{{ route('results.reopen', [$arm, 'term' => $term->ulid]) }}">@csrf<x-secondary-button type="submit">Send back to draft</x-secondary-button></form>
                    @endif
                @endcan
                @if ($canPublish && $publication->status === 'approved')
                    <form method="POST" action="{{ route('results.publish', [$arm, 'term' => $term->ulid]) }}" onsubmit="return confirm('Publish? Scores lock and parents can see results.')">@csrf<x-primary-button>Publish</x-primary-button></form>
                @endif
            @endunless
            @can('reports.print')
                @if ($summaries->isNotEmpty())
                    <form method="POST" action="{{ route('results.bulk', [$arm, 'term' => $term->ulid]) }}">@csrf<x-secondary-button type="submit">Print all report cards</x-secondary-button></form>
                @endif
            @endcan
        </div>
    </x-card>

    @if ($summaries->isEmpty())
        <x-card><p class="text-sm text-gray-600">Nothing computed yet. Press Recompute once teachers have entered scores.</p></x-card>
    @else
        @can('results.approve')
            @if ($currentSchool->hasModule('ai_insights') && ! $publication->isPublished())
                <div class="flex flex-wrap items-center justify-end gap-3">
                    @if ($comments->whereNotNull('principal_draft')->isNotEmpty())<span class="text-xs text-amber-700">Amber boxes are AI drafts. Saving approves them.</span>@endif
                    <form method="POST" action="{{ route('results.comments.draft', [$arm, 'term' => $term->ulid]) }}">@csrf<button class="btn btn-secondary text-sm">✨ Draft principal's comments with AI</button></form>
                </div>
            @endif
        @endcan
        <form method="POST" action="{{ route('results.comments', [$arm, 'term' => $term->ulid]) }}">
            @csrf @method('PUT')
            <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-gray-50 text-gray-500">
                        <tr>
                            <th class="p-2 text-left sticky left-0 bg-gray-50">Student</th>
                            @foreach ($subjects as $s)<th class="p-2 whitespace-nowrap" title="{{ $s->name }}">{{ $s->code ?: \Illuminate\Support\Str::limit($s->name, 10) }}</th>@endforeach
                            <th class="p-2">Total</th><th class="p-2">Avg</th><th class="p-2">Pos.</th>
                            @can('results.approve')<th class="p-2 text-left">Principal's comment</th>@endcan
                            <th class="p-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($summaries as $sum)
                            <tr>
                                <td class="p-2 sticky left-0 bg-white whitespace-nowrap">{{ $sum->student->last_name }}, {{ $sum->student->first_name }}</td>
                                @foreach ($subjects as $s)
                                    @php($cell = $cells[$sum->student_id.'|'.$s->id] ?? null)
                                    <td class="p-2 text-center {{ $cell && in_array($cell->grade, ['F9', 'F']) ? 'text-red-700' : '' }}">{{ $cell ? rtrim(rtrim(number_format($cell->total, 1), '0'), '.') : '' }}<span class="text-gray-400"> {{ $cell?->grade }}</span></td>
                                @endforeach
                                <td class="p-2 text-center">{{ number_format($sum->total, 1) }}</td>
                                <td class="p-2 text-center">{{ number_format($sum->average, 2) }}</td>
                                <td class="p-2 text-center">{{ $sum->position }}</td>
                                @can('results.approve')
                                    <td class="p-1 min-w-64">
                                        <input type="text" maxlength="500" name="comments[{{ $sum->student_id }}]" aria-label="Principal's comment for {{ $sum->student->fullName() }}"
                                            value="{{ $comments[$sum->student_id]->principal_draft ?? $comments[$sum->student_id]->principal_comment ?? $suggester->principal((float) $sum->average) }}"
                                            @disabled($publication->isPublished()) class="w-full rounded-md text-xs {{ ($comments[$sum->student_id]->principal_draft ?? null) ? 'border-amber-400 bg-amber-50' : 'border-gray-300' }}">
                                    </td>
                                @endcan
                                <td class="p-2">@can('reports.print')<a class="text-indigo-700 hover:underline" href="{{ route('results.report', [$sum->student, 'term' => $term->ulid]) }}">Card</a>@endcan</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @can('results.approve')
                @unless ($publication->isPublished())<div class="mt-3"><x-primary-button>Save principal's comments</x-primary-button></div>@endunless
            @endcan
        </form>
    @endif

    @if ($audits->isNotEmpty())
        <x-card title="Changes after publication">
            <x-table :headers="['When', 'Who', 'Student', 'Subject', 'Change', 'Reason']">
                @foreach ($audits as $a)
                    <tr>
                        <td class="p-3 whitespace-nowrap">{{ $a->created_at->format('j M Y H:i') }}</td>
                        <td class="p-3">{{ $a->user?->name }}</td>
                        <td class="p-3">{{ $a->score->student->fullName() }}</td>
                        <td class="p-3">{{ $a->score->subject->name }}</td>
                        <td class="p-3">{{ $a->old_value ?? '–' }} → {{ $a->new_value ?? '–' }}</td>
                        <td class="p-3">{{ $a->reason }}</td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    @endif
</x-page>
