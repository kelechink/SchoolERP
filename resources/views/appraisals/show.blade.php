@php($tones = ['good' => 'text-green-700', 'ok' => 'text-amber-700', 'bad' => 'text-red-700'])
@php($editable = $canEdit && $appraisal->status !== 'acknowledged')
<x-page :title="$appraisal->staff->fullName().': '.$appraisal->term->name.' appraisal'" width="max-w-4xl">
    <p class="text-sm text-gray-600">{{ $appraisal->staff->job_title }}{{ $appraisal->staff->department ? ' · '.$appraisal->staff->department->name : '' }} · {{ ucfirst($appraisal->status) }}{{ $appraisal->appraiser ? ' · appraised by '.$appraisal->appraiser->name : '' }}</p>

    <x-card title="The term in figures" :subtitle="$appraisal->status === 'draft' ? 'Worked out from the school records today. They are saved when the appraisal is shared.' : 'As at '.$appraisal->shared_at?->format('j M Y').'.'">
        <dl class="grid gap-3 sm:grid-cols-2 text-sm">
            @foreach (\App\Services\Payroll\StaffIndicators::lines($indicators ?? []) as [$label, $value, $tone])
                <div><dt class="text-gray-500">{{ $label }}</dt><dd class="font-medium {{ $tones[$tone] ?? '' }}">{{ $value }}</dd></div>
            @endforeach
        </dl>
    </x-card>

    @if ($editable)
        <form method="POST" action="{{ route('appraisals.update', $appraisal) }}" class="space-y-6">@csrf @method('PUT')
    @endif
    <x-card title="Ratings" subtitle="5 Outstanding · 4 Very good · 3 Good · 2 Needs improvement · 1 Unsatisfactory">
        <x-input-error :messages="$errors->get('ratings')" class="mb-2" />
        <div class="divide-y">
            @foreach (\App\Models\Appraisal::CRITERIA as $key => $label)
                @php($v = (int) old('ratings.'.$key, $appraisal->ratings[$key] ?? 0))
                <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="text-sm">{{ $label }}</span>
                    @if ($editable)
                        <div class="flex gap-1">@foreach ([1, 2, 3, 4, 5] as $n)
                            <label class="cursor-pointer"><input type="radio" class="peer sr-only" name="ratings[{{ $key }}]" value="{{ $n }}" @checked($v === $n)><span class="inline-flex h-8 w-8 items-center justify-center rounded-md border text-sm peer-checked:bg-indigo-700 peer-checked:text-white peer-focus-visible:ring-2">{{ $n }}</span></label>
                        @endforeach</div>
                    @else
                        <span class="text-sm font-medium">{{ $v ? $v.' · '.\App\Models\Appraisal::SCALE[$v] : '—' }}</span>
                    @endif
                </div>
            @endforeach
        </div>
        @if ($appraisal->overall)<p class="mt-3 text-sm">Overall: <strong>{{ $appraisal->overall }} / 5</strong></p>@endif
    </x-card>
    <x-card title="Comments">
        @if ($editable)
            <div class="grid gap-3">
                <x-field name="strengths" label="Strengths" type="textarea" :value="$appraisal->strengths" />
                <x-field name="improvements" label="Areas to improve and support offered" type="textarea" :value="$appraisal->improvements" />
            </div>
        @else
            <p class="text-sm"><span class="text-gray-500">Strengths:</span> {{ $appraisal->strengths ?: '—' }}</p>
            <p class="mt-2 text-sm"><span class="text-gray-500">To improve:</span> {{ $appraisal->improvements ?: '—' }}</p>
        @endif
        @if ($appraisal->staff_comment)<p class="mt-3 text-sm"><span class="text-gray-500">{{ $appraisal->staff->first_name }}'s comment:</span> {{ $appraisal->staff_comment }}</p>@endif
    </x-card>
    @if ($editable)
            <div class="flex gap-3">
                <x-secondary-button type="submit" name="action" value="save">Save draft</x-secondary-button>
                <x-primary-button name="action" value="share">{{ $appraisal->status === 'shared' ? 'Update and share' : 'Share with '.$appraisal->staff->first_name }}</x-primary-button>
            </div>
        </form>
    @endif

    @if ($isMine && $appraisal->status === 'shared')
        <x-card title="Acknowledge">
            <form method="POST" action="{{ route('appraisals.acknowledge', $appraisal) }}" class="space-y-3">@csrf
                <x-field name="staff_comment" label="Your comment (optional)" type="textarea" />
                <x-primary-button>I have read this appraisal</x-primary-button>
            </form>
        </x-card>
    @endif
</x-page>
