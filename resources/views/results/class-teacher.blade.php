<x-page :title="'My class: '.$arm->label()" width="max-w-7xl">
    <p class="text-sm text-gray-600">{{ $term->label() }} · Ratings run from 5 (excellent) to 1 (poor). A suggested comment is shown when the student's average is ready; edit it freely.</p>
    @if ($locked)<p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">These results are published.</p>@endif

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
                            <textarea name="students[{{ $student->id }}][comment]" rows="2" maxlength="500" class="mt-1 w-full border-gray-300 rounded-md text-sm">{{ $c?->class_teacher_comment ?? ($avg !== null ? $suggester->classTeacher($student->first_name, (float) $avg) : '') }}</textarea>
                        </label>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-x-4 gap-y-1">
                        @foreach ($traits as $domain => $list)
                            @foreach ($list as $trait)
                                <label class="flex items-center justify-between gap-2 text-sm">
                                    <span>{{ $trait }}</span>
                                    <select name="students[{{ $student->id }}][traits][{{ $trait }}]" class="border-gray-300 rounded-md text-sm py-1">
                                        <option value="">–</option>
                                        @for ($r = 5; $r >= 1; $r--)
                                            <option value="{{ $r }}" @selected(($ratings[$student->id.'|'.$trait] ?? null) == $r)>{{ $r }}</option>
                                        @endfor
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
