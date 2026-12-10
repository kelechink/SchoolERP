<x-page :title="'My class: '.$arm->label()" width="max-w-7xl">
    <p class="text-sm text-gray-600">{{ $term->label() }} · Ratings run from 5 (excellent) to 1 (poor). A suggested comment is shown when the student's average is ready; edit it freely.</p>
    @if ($locked)<p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">These results are published.</p>@endif
    @if ($canDraft && ! $locked)
        <div class="surface flex flex-wrap items-center justify-between gap-3 p-4">
            <p class="text-sm text-gray-600">Let AI draft a personal comment for each child from their results, best and weakest subjects, behaviour ratings and attendance. Nothing is final until you save the class.</p>
            <form method="POST" action="{{ route('results.class.draft', $arm) }}">@csrf<button class="btn btn-secondary">✨ Draft comments with AI</button></form>
        </div>
    @endif

    <form method="POST" action="{{ route('results.class.update', $arm) }}" class="space-y-4">
        @csrf @method('PUT')
        @foreach ($students as $student)
            @php($c = $comments[$student->id] ?? null)
            @php($avg = $summaries[$student->id]->average ?? null)
            <x-card :title="$student->fullName()" :subtitle="$avg !== null ? 'Average '.number_format($avg, 1) : 'Average not computed yet'">
                <div class="grid lg:grid-cols-2 gap-4">
                    <div class="space-y-3">
                        <div class="grid grid-cols-2 gap-2">
                            <label class="text-sm">Days present
                                <input type="number" min="0" name="students[{{ $student->id }}][days_present]" value="{{ $c?->days_present }}" class="mt-1 w-full border-gray-300 rounded-md text-sm">
                            </label>
                            <label class="text-sm">Days absent
                                <input type="number" min="0" name="students[{{ $student->id }}][days_absent]" value="{{ $c?->days_absent }}" class="mt-1 w-full border-gray-300 rounded-md text-sm">
                            </label>
                        </div>
                        <label class="block text-sm">Class teacher's comment
                            @if ($c?->class_teacher_draft)<span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800">AI draft · review, then save to approve</span>@endif
                            <textarea name="students[{{ $student->id }}][comment]" rows="3" maxlength="500" class="mt-1 w-full rounded-md text-sm {{ $c?->class_teacher_draft ? 'border-amber-400 bg-amber-50' : 'border-gray-300' }}">{{ $c?->class_teacher_draft ?? $c?->class_teacher_comment ?? ($avg !== null ? $suggester->classTeacher($student->first_name, (float) $avg) : '') }}</textarea>
                        </label>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-x-4 gap-y-1">
                        @foreach ($traits as $domain => $list)
                            @foreach ($list as $trait)
                                <label class="flex items-center justify-between gap-2 text-sm">
                                    <span>{{ $trait }}</span>
                                    <select name="students[{{ $student->id }}][traits][{{ $trait }}]" class="border-gray-300 rounded-md text-sm py-1">
                                        <option value="">–</option>
                                        @foreach ($traitScale as $r => $word)
                                            <option value="{{ $r }}" @selected(($ratings[$student->id.'|'.$trait] ?? null) == $r)>{{ $r }} · {{ $word }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            </x-card>
        @endforeach
        <div class="sticky bottom-0 bg-gray-100 py-3"><x-primary-button>Save class</x-primary-button></div>
    </form>
</x-page>
