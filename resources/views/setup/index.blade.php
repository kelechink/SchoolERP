<x-page title="Setup">
    @unless ($hasStructure)
        <x-card title="Start with the standard Nigerian structure" subtitle="Creates the session and three terms, sections, classes, arms, subjects per class, WAEC and A–F grading, and CA 40 / exam 60. You can change everything afterwards.">
            <form method="POST" action="{{ route('setup.standard') }}" class="space-y-4">
                @csrf
                <fieldset>
                    <legend class="text-sm font-medium text-gray-700">Sections your school runs</legend>
                    <div class="mt-2 flex flex-wrap gap-4">
                        @foreach ($sections as $code => [$name, $classes])
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input type="checkbox" name="sections[]" value="{{ $code }}" checked class="rounded border-gray-300">
                                {{ $name }} <span class="text-gray-500">({{ implode(', ', $classes) }})</span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('sections')" class="mt-1" />
                </fieldset>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-select name="naming" label="What you call your classes" :options="$namings" value="nigerian" help="You can rename any class afterwards." />
                    <x-select name="formula" label="How the 100 marks are shared" :options="$formulas" value="ca40" help="Each section can use a different formula later." />
                    <x-field name="arms" label="Arms in every class" value="A" help="Comma-separated, e.g. A, B or Gold, Silver." />
                    <x-field name="start_year" label="Current session starts in" type="number" :value="now()->month >= 8 ? now()->year : now()->year - 1" />
                </div>
                <x-primary-button>Create structure</x-primary-button>
            </form>
        </x-card>
    @endunless

    <x-card title="Getting started" subtitle="{{ collect($steps)->where(1, true)->count() }} of {{ count($steps) }} done">
        <ol class="divide-y divide-gray-100">
            @foreach ($steps as $i => [$label, $done, $url])
                <li class="flex items-center justify-between py-3">
                    <span class="flex items-center gap-3">
                        <span @class(['flex h-6 w-6 items-center justify-center rounded-full text-xs', 'bg-green-600 text-white' => $done, 'bg-gray-200 text-gray-600' => ! $done])>{{ $done ? '✓' : $i + 1 }}</span>
                        <span @class(['text-gray-500 line-through' => $done])>{{ $label }}</span>
                    </span>
                    <a href="{{ $url }}" class="text-sm text-indigo-700 hover:underline">{{ $done ? 'Review' : 'Open' }}</a>
                </li>
            @endforeach
        </ol>
    </x-card>
</x-page>
