@php($tz = config('figureedu.timezone'))
<x-page :title="'New test: '.$class->name.' '.$subject->name" width="max-w-4xl">
    <form method="POST" action="{{ route('cbt.store', $pair) }}" class="space-y-6" x-data="{ picked: {{ json_encode(array_map('intval', old('question_ids', $questions->pluck('id')->all()))) }} }">@csrf
        <x-card>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-field name="title" label="Title" :value="'First CA test: '.$subject->name" required class="sm:col-span-2" />
                <x-field name="instructions" label="Instructions for students (optional)" type="textarea" class="sm:col-span-2" value="Answer all questions. You can change an answer until you submit." />
                <x-field name="opens_at" label="Opens" type="datetime-local" :value="now($tz)->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')" required />
                <x-field name="closes_at" label="Closes" type="datetime-local" :value="now($tz)->addDay()->setTime(13, 0)->format('Y-m-d\TH:i')" required />
                <x-field name="duration_minutes" label="Time allowed (minutes)" type="number" value="30" required />
                <x-field name="question_count" label="Questions per student" type="number" :value="min(20, $questions->count())" required help="Drawn at random from the questions ticked below when shuffling is on." />
                <x-select name="assessment_component_id" label="Send scores to this CA column (optional)" :options="$components" placeholder="Don't send" />
                <div class="space-y-2 pt-6 text-sm">
                    <label class="flex items-center gap-2"><input type="hidden" name="shuffle" value="0"><input type="checkbox" name="shuffle" value="1" checked class="rounded border-gray-300"> Shuffle questions and options for each student</label>
                    <label class="flex items-center gap-2"><input type="hidden" name="show_score" value="0"><input type="checkbox" name="show_score" value="1" checked class="rounded border-gray-300"> Show students their score when they submit</label>
                </div>
            </div>
            <p class="mt-4 text-sm font-medium">Arms sitting the test</p>
            <div class="mt-1 flex flex-wrap gap-4">@foreach ($arms as $arm)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="arm_ids[]" value="{{ $arm->id }}" checked class="rounded border-gray-300"> {{ $arm->label() }}</label>@endforeach</div>
            <x-input-error :messages="$errors->get('arm_ids')" />
        </x-card>
        <x-card>
            <div class="flex items-center justify-between"><h3 class="font-medium">Questions (<span x-text="picked.length"></span> of {{ $questions->count() }} chosen)</h3>
                <div class="space-x-3 text-sm"><button type="button" class="underline" x-on:click="picked = {{ json_encode($questions->pluck('id')) }}">All</button><button type="button" class="underline" x-on:click="picked = []">None</button></div></div>
            <x-input-error :messages="$errors->get('question_ids')" />
            <ul class="mt-3 divide-y text-sm">
                @foreach ($questions as $q)
                    <li class="py-2"><label class="flex gap-2"><input type="checkbox" name="question_ids[]" value="{{ $q->id }}" x-model.number="picked" class="mt-0.5 rounded border-gray-300"> <span>{{ $q->body }} <span class="text-xs text-gray-500">{{ $q->topic }}</span></span></label></li>
                @endforeach
            </ul>
        </x-card>
        <x-primary-button>Save draft</x-primary-button>
    </form>
</x-page>
