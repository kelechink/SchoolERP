<x-page title="Grading and CA/exam columns" width="max-w-5xl">
    @foreach ($sections as $section)
        <x-card :title="$section->name" subtitle="Columns must add up to 100. Each section can share the marks differently.">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-3 rounded-lg bg-gray-50 p-3">
                <form method="POST" action="{{ route('setup.sections.profile', $section) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="text-sm">
                        <span class="block text-xs font-medium text-gray-600">Curriculum profile</span>
                        <select name="profile" class="input mt-1 text-sm" aria-label="Curriculum profile for {{ $section->name }}">
                            @foreach ($profiles as $key => $p)<option value="{{ $key }}" @selected($section->curriculum === $key) title="{{ $p['description'] }}">{{ $p['label'] }}</option>@endforeach
                        </select>
                    </label>
                    <button class="btn btn-secondary text-sm" onclick="return confirm('Apply this profile? It sets the grading scale, the CA/exam split (unless scores exist) and the report layout.')">Apply</button>
                </form>
                <div class="flex items-center gap-3 text-sm">
                    <span class="text-xs text-gray-500">{{ $section->gradingScale?->type === 'descriptive' ? 'Records observations' : 'Records scores' }}</span>
                    <a href="{{ route('setup.report-design', $section) }}" class="btn btn-secondary text-sm">Design report card</a>
                </div>
            </div>
            <form method="POST" action="{{ route('setup.sections.update', $section) }}" class="space-y-4" x-data="{ rows: {{ Js::from($section->components->map(fn ($c) => ['name' => $c->name, 'max_score' => $c->max_score])->values()) }}, exam: {{ (int) $section->components->search(fn ($c) => $c->is_exam) }}, formulas: {{ Js::from($formulas) }} }">
                @csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="name" label="Section name" :value="$section->name" :id="'section-'.$section->ulid" />
                    <x-select name="grading_scale_id" label="Grading scale" :options="$scales->pluck('name', 'id')" :value="$section->grading_scale_id" placeholder="None" :id="'scale-'.$section->ulid" />
                </div>
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-medium text-gray-700">Columns</p>
                        <label class="text-xs text-gray-600">Start from a common formula
                            <select class="ml-1 border-gray-300 rounded-md text-xs" @change="if ($event.target.value) { const f = formulas[$event.target.value]; rows = JSON.parse(JSON.stringify(f.rows)); exam = f.exam; } $event.target.value = ''">
                                <option value="">Choose…</option>
                                @foreach ($formulas as $key => $f)<option value="{{ $key }}">{{ $f['label'] }}</option>@endforeach
                            </select>
                        </label>
                    </div>
                    <template x-for="(row, i) in rows" :key="i">
                        <div class="mt-2 flex items-center gap-2">
                            <input type="text" :name="`components[${i}][name]`" x-model="row.name" class="w-40 border-gray-300 rounded-md text-sm" required>
                            <input type="number" :name="`components[${i}][max_score]`" x-model.number="row.max_score" min="1" max="100" class="w-24 border-gray-300 rounded-md text-sm" required>
                            <label class="text-xs text-gray-600 inline-flex items-center gap-1"><input type="radio" name="exam_index" :value="i" x-model.number="exam"> exam</label>
                            <button type="button" class="text-xs text-red-600" @click="rows.splice(i, 1)" x-show="rows.length > 1">Remove</button>
                        </div>
                    </template>
                    <p class="mt-2 text-sm" :class="rows.reduce((t, r) => t + Number(r.max_score || 0), 0) === 100 ? 'text-green-700' : 'text-red-700'">
                        Total: <span x-text="rows.reduce((t, r) => t + Number(r.max_score || 0), 0)"></span> / 100
                    </p>
                    <button type="button" class="mt-1 text-sm text-indigo-700" @click="rows.push({ name: '', max_score: 10 })">+ Add column</button>
                    <x-input-error :messages="$errors->get('components')" class="mt-1" />
                </div>
                <x-primary-button>Save {{ $section->name }}</x-primary-button>
            </form>
        </x-card>
    @endforeach

    @foreach ($scales as $scale)
        <x-card :title="'Grading scale: '.$scale->name" subtitle="Bands must cover 0–100 without overlaps.">
            <form method="POST" action="{{ route('setup.scales.update', $scale) }}" x-data="{ bands: {{ Js::from($scale->bands->map(fn ($b) => ['grade' => $b->grade, 'min_score' => (float) $b->min_score, 'max_score' => (float) $b->max_score, 'remark' => $b->remark, 'point' => $b->point === null ? null : (float) $b->point])->values()) }} }">
                @csrf @method('PUT')
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead class="text-left text-gray-500"><tr><th class="pr-2">Grade</th><th class="pr-2">From</th><th class="pr-2">To</th><th class="pr-2">Remark</th><th>Point</th><th></th></tr></thead>
                        <tbody>
                            <template x-for="(b, i) in bands" :key="i">
                                <tr>
                                    <td class="pr-2 py-1"><input :name="`bands[${i}][grade]`" x-model="b.grade" class="w-16 border-gray-300 rounded-md text-sm" required></td>
                                    <td class="pr-2"><input type="number" step="0.01" :name="`bands[${i}][min_score]`" x-model="b.min_score" class="w-20 border-gray-300 rounded-md text-sm" required></td>
                                    <td class="pr-2"><input type="number" step="0.01" :name="`bands[${i}][max_score]`" x-model="b.max_score" class="w-20 border-gray-300 rounded-md text-sm" required></td>
                                    <td class="pr-2"><input :name="`bands[${i}][remark]`" x-model="b.remark" class="w-32 border-gray-300 rounded-md text-sm"></td>
                                    <td class="pr-2"><input type="number" step="0.01" :name="`bands[${i}][point]`" x-model="b.point" class="w-16 border-gray-300 rounded-md text-sm"></td>
                                    <td><button type="button" class="text-xs text-red-600" @click="bands.splice(i, 1)">Remove</button></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="mt-2 text-sm text-indigo-700" @click="bands.push({ grade: '', min_score: 0, max_score: 0, remark: '', point: null })">+ Add band</button>
                <x-input-error :messages="$errors->get('bands')" class="mt-1" />
                <div class="mt-3"><x-primary-button>Save scale</x-primary-button></div>
            </form>
        </x-card>
    @endforeach

    <x-card title="New grading scale">
        <form method="POST" action="{{ route('setup.scales.store') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <x-field name="name" label="Name" />
            <x-select name="type" label="Type" :options="['score' => 'Grades from scores', 'percentage' => 'Percentage', 'descriptive' => 'Descriptive observations (early years)']" />
            <x-primary-button>Create</x-primary-button>
        </form>
    </x-card>
</x-page>
