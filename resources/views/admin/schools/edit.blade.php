<x-app-layout>
    <x-slot name="title">Edit {{ $school->name }}</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Edit {{ $school->name }}</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <form method="POST" action="{{ route('admin.schools.update', $school) }}" class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @csrf
            @method('PUT')
            <div class="bg-white shadow-sm rounded-lg p-6 space-y-4">
                @include('admin.schools._form')
                <div>
                    <x-input-label for="status" value="Status" />
                    <select id="status" name="status" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                        @foreach (['active' => 'Active', 'read_only' => 'Read-only (unpaid)', 'suspended' => 'Suspended'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('status', $school->status) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-medium text-gray-900">Modules</h3>
                <p class="text-sm text-gray-600">Ticked modules are visible to the school. Bold ones are included in the current plan.</p>
                @php($enabled = old('modules', $school->modules->where('enabled', true)->pluck('module')->all()))
                <div class="mt-4 grid gap-2 sm:grid-cols-2">
                    @foreach (config('figureedu.modules') as $key => $module)
                        <label class="inline-flex items-center gap-2 text-sm">
                            <input type="checkbox" name="modules[]" value="{{ $key }}" class="rounded border-gray-300" @checked(in_array($key, $enabled, true))>
                            <span @class(['font-semibold' => in_array($key, $planModules, true)])>{{ $module['name'] }}</span>
                            @if ($module['plan'] === 'addon')<span class="text-xs text-gray-500">add-on</span>@endif
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('modules.*')" class="mt-2" />
            </div>

            <x-primary-button>Save</x-primary-button>
        </form>
    </div>
</x-app-layout>
