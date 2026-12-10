<x-page title="Results" :actions="null">
    <p class="text-sm text-gray-600">{{ $term->label() }}@can('imports.run') @can('results.override') · <a class="text-indigo-700 hover:underline" href="{{ route('imports.create', 'results') }}">Import earlier terms' results</a>@endcan @endcan</p>

    @if ($rows->isNotEmpty())
        <x-card title="My subjects" subtitle="Enter scores for each class you teach. Cells save as you type.">
            <ul class="divide-y divide-gray-100">
                @foreach ($rows as $row)
                    @php($a = $row['assignment'])
                    @php($pct = $row['expected'] ? min(100, round($row['entered'] / $row['expected'] * 100)) : 0)
                    <li class="py-3 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <a class="font-medium text-indigo-700 hover:underline" href="{{ $row['observes'] ? route('results.observations', [$a->classArm, $a->subject]) : route('results.grid', [$a->classArm, $a->subject]) }}">{{ $a->classArm->label() }} · {{ $a->subject->name }}</a>
                            <p class="text-xs text-gray-500">{{ $row['entered'] }} of {{ $row['expected'] }} {{ $row['observes'] ? 'children observed' : 'scores entered' }}</p>
                        </div>
                        <div class="w-40 h-2 bg-gray-100 rounded" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="h-2 rounded {{ $pct === 100.0 || $pct === 100 ? 'bg-green-500' : 'bg-indigo-500' }}" style="width: {{ $pct }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @if ($classTeacherArms->isNotEmpty())
        <x-card title="My class" subtitle="Behaviour ratings, attendance and your comment for each student.">
            <ul class="space-y-2">
                @foreach ($classTeacherArms as $arm)
                    <li><a class="text-indigo-700 hover:underline" href="{{ route('results.class', $arm) }}">{{ $arm->label() }}</a></li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @if ($reviewArms->isNotEmpty())
        <x-card title="Broadsheets" subtitle="Check, approve and publish each class.">
            <div class="mb-3 flex justify-end"><a href="{{ route('results.national-ca') }}" class="text-sm text-indigo-700 hover:underline">National CA export →</a></div>
            <x-table :headers="['Class', 'Status', '']">
                @foreach ($reviewArms as $arm)
                    @php($status = $publications[$arm->id]->status ?? 'draft')
                    <tr>
                        <td class="p-3">{{ $arm->label() }}</td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded text-xs {{ ['draft' => 'bg-gray-100 text-gray-700', 'approved' => 'bg-amber-100 text-amber-800', 'published' => 'bg-green-100 text-green-800'][$status] }}">{{ ucfirst($status) }}</span></td>
                        <td class="p-3 text-right"><a class="text-indigo-700 hover:underline" href="{{ route('results.broadsheet', $arm) }}">Open</a></td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    @endif

    @if ($rows->isEmpty() && $classTeacherArms->isEmpty() && $reviewArms->isEmpty())
        <x-card><p class="text-sm text-gray-600">You have no subjects assigned this term. Ask the admin officer to assign you in Setup.</p></x-card>
    @endif
</x-page>
