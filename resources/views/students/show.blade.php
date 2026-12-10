<x-page :title="$student->fullName()" width="max-w-5xl">
    <x-slot name="actions">
        <x-button-link variant="secondary" :href="route('students.id-card', $student)">ID card</x-button-link>
        @can('students.manage')<x-button-link :href="route('students.edit', $student)">Edit</x-button-link>@endcan
    </x-slot>

    @if ($student->status !== 'active')
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">
            {{ ucfirst($student->status) }} on {{ $student->left_on?->format('j M Y') }}. {{ $student->left_reason }}
        </p>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-2">
            <div class="flex gap-4">
                @if ($student->photo_path)
                    <img src="{{ route('students.photo', $student) }}" alt="" class="h-24 w-24 rounded object-cover">
                @endif
                <dl class="grid flex-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Admission no.</dt><dd>{{ $student->admission_no }}</dd></div>
                    <div><dt class="text-gray-500">Class</dt><dd>{{ $student->enrollments->firstWhere('academic_session_id', \App\Models\AcademicSession::current()?->id)?->classArm->label() ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Gender</dt><dd>{{ ucfirst($student->gender) }}</dd></div>
                    <div><dt class="text-gray-500">Date of birth</dt><dd>{{ $student->date_of_birth?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Admitted</dt><dd>{{ $student->admitted_on?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Previous school</dt><dd>{{ $student->previous_school ?? '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Address</dt><dd>{{ $student->address ?? '—' }}</dd></div>
                    @if ($canSeeSensitive)
                        <div><dt class="text-gray-500">NIN</dt><dd>{{ $student->nin ?? '—' }}</dd></div>
                        <div><dt class="text-gray-500">NLIN</dt><dd>{{ $student->nlin ?? '—' }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-gray-500">Medical notes</dt><dd>{{ $student->medical_notes ?? '—' }}</dd></div>
                    @endif
                </dl>
            </div>
        </x-card>

        <x-card title="Class history">
            <ul class="space-y-1 text-sm">
                @foreach ($student->enrollments->sortByDesc('academic_session_id') as $e)
                    <li>{{ $e->academicSession->name }}: {{ $e->classArm->label() }} <span class="text-gray-500">{{ $e->status }}</span></li>
                @endforeach
            </ul>
        </x-card>
    </div>

    <x-card title="Parents and guardians">
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($student->guardians as $g)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span><a href="{{ route('guardians.show', $g) }}" class="font-medium hover:underline">{{ $g->name }}</a>
                        <span class="text-gray-500">· {{ $g->pivot->relationship }} · {{ \App\Support\Phone::local($g->phone) }}</span>
                        @if ($g->pivot->is_primary)<span class="text-xs text-gray-500">primary</span>@endif
                    </span>
                    @can('guardians.manage')
                        <form method="POST" action="{{ route('students.guardians.detach', [$student, $g]) }}">@csrf @method('DELETE')<button class="text-red-600 text-xs hover:underline">Unlink</button></form>
                    @endcan
                </li>
            @endforeach
        </ul>
        @can('guardians.manage')
            <details class="mt-3">
                <summary class="cursor-pointer text-sm text-indigo-700">Link another parent</summary>
                <form method="POST" action="{{ route('students.guardians.attach', $student) }}" class="mt-3 grid gap-3 sm:grid-cols-4 items-end">
                    @csrf
                    <x-field name="name" label="Name" />
                    <x-field name="phone" label="Phone" type="tel" />
                    <x-select name="relationship" label="Relationship" :options="['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian', 'sponsor' => 'Sponsor']" />
                    <x-primary-button>Link</x-primary-button>
                </form>
            </details>
        @endcan
    </x-card>

    @if ($siblings->isNotEmpty())
        <x-card title="Siblings">
            <ul class="text-sm space-y-1">
                @foreach ($siblings as $s)
                    <li><a href="{{ route('students.show', $s) }}" class="hover:underline">{{ $s->fullName() }}</a> <span class="text-gray-500">{{ $s->admission_no }}</span></li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @if ($transfers->isNotEmpty())
        <x-card title="Campus transfers">
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($transfers as $t)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>
                            @if ($t->from_student_id === $student->id)
                                Moved to <b>{{ $t->toSchool->campusLabel() }}</b>
                            @else
                                Joined from <b>{{ $t->fromSchool->campusLabel() }}</b>
                            @endif
                            <span class="text-gray-500">· {{ $t->created_at->format('j M Y') }}{{ $t->reason ? ' · '.$t->reason : '' }}</span>
                        </span>
                        @if ($t->balance_kobo > 0)<span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">₦{{ number_format($t->balance_kobo / 100) }} owed at {{ $t->fromSchool->campusLabel() }}</span>@endif
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-gray-500">Results, fees and attendance stay on the campus where they happened.</p>
        </x-card>
    @endif

    @if ($otherCampuses->isNotEmpty() && $student->status === 'active')
        @can('students.manage')
            <x-card title="Move to another campus">
                <form method="POST" action="{{ route('students.transfer', $student) }}" class="grid items-end gap-3 sm:grid-cols-4"
                      x-data="{ campus: '', arms: [], async load() { this.arms = this.campus ? await (await fetch('{{ url('/campuses') }}/' + this.campus + '/arms', { headers: { Accept: 'application/json' } })).json() : [] } }">
                    @csrf
                    <label class="text-sm"><span class="mb-1 block font-medium text-gray-700">Campus</span>
                        <select name="campus" x-model="campus" @change="load()" class="input w-full" required>
                            <option value="">Choose…</option>
                            @foreach ($otherCampuses as $c)<option value="{{ $c->slug }}">{{ $c->campusLabel() }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm"><span class="mb-1 block font-medium text-gray-700">Class</span>
                        <select name="arm" class="input w-full" required>
                            <template x-for="a in arms" :key="a.ulid"><option :value="a.ulid" x-text="a.label"></option></template>
                        </select>
                    </label>
                    <x-field name="reason" label="Reason (optional)" />
                    <x-primary-button onclick="return confirm('Move this student? This record will be kept here as transferred, and a new one opened at the other campus.')">Transfer</x-primary-button>
                </form>
                <p class="mt-2 text-xs text-gray-500">The student keeps their history here; parents and photo go across. Any unpaid fees stay on this campus.</p>
            </x-card>
        @endcan
    @endif

    @can('students.manage')
        <x-card title="Leaving the school">
            @if ($student->status === 'active')
                <form method="POST" action="{{ route('students.leave', $student) }}" class="grid gap-3 sm:grid-cols-4 items-end">
                    @csrf
                    <x-select name="status" label="Reason" :options="['withdrawn' => 'Withdrawn', 'transferred' => 'Transferred out']" />
                    <x-field name="left_on" label="Date" type="date" :value="now()->toDateString()" />
                    <x-field name="left_reason" label="Notes" />
                    <x-danger-button>Record</x-danger-button>
                </form>
            @elseif (in_array($student->status, ['withdrawn', 'transferred']) && ! $transfers->contains('from_student_id', $student->id))
                <form method="POST" action="{{ route('students.reinstate', $student) }}">@csrf<x-secondary-button type="submit">Reinstate</x-secondary-button></form>
            @endif
        </x-card>
    @endcan
</x-page>
