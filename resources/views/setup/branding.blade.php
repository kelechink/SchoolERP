<x-page title="Branding and school rules" width="max-w-3xl">
    <form method="POST" action="{{ route('setup.branding.update') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        <x-card title="Branding">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2 flex items-center gap-4">
                    @if ($school->logo_path)
                        <img src="{{ route('school.logo') }}" alt="School logo" class="h-16 w-16 object-contain">
                    @endif
                    <div>
                        <x-input-label for="logo" value="Logo (PNG or JPG, under 1 MB)" />
                        <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 text-sm">
                        <x-input-error :messages="$errors->get('logo')" class="mt-1" />
                    </div>
                </div>
                <div>
                    <x-input-label for="primary_colour" value="Primary colour" />
                    <input id="primary_colour" name="primary_colour" type="color" value="{{ old('primary_colour', $school->primary_colour) }}" class="mt-1 h-10 w-20">
                </div>
                <div>
                    <x-input-label for="secondary_colour" value="Secondary colour" />
                    <input id="secondary_colour" name="secondary_colour" type="color" value="{{ old('secondary_colour', $school->secondary_colour) }}" class="mt-1 h-10 w-20">
                </div>
                <x-field name="address" label="Address (on report cards)" :value="$school->address" class="sm:col-span-2" />
                <x-field name="phone" label="Phone" :value="$school->phone" />
                <x-field name="email" label="Email" type="email" :value="$school->email" />
            </div>
        </x-card>

        <x-card title="School rules" subtitle="Only the proprietor can change these.">
            <div class="space-y-4">
                <x-field name="admission_prefix" label="Admission number prefix" :value="$school->setting('admission_prefix')" help="e.g. GHS gives GHS/2026/0001. Leave blank to use the school's short name." />
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="positions_enabled" value="0">
                    <input type="checkbox" name="positions_enabled" value="1" class="rounded border-gray-300" @checked($school->setting('positions_enabled'))>
                    Show class and subject positions on report cards
                </label>
                <fieldset>
                    <legend class="text-sm font-medium text-gray-700">Who can publish results</legend>
                    @foreach (['principal' => 'Principal / head teacher', 'proprietor' => 'Proprietor'] as $role => $label)
                        <label class="mt-1 flex items-center gap-2 text-sm">
                            <input type="checkbox" name="result_publishers[]" value="{{ $role }}" class="rounded border-gray-300" @checked(in_array($role, $school->setting('result_publishers')))> {{ $label }}
                        </label>
                    @endforeach
                </fieldset>
                <x-select name="fee_clearance_rule" label="What parents who owe fees can see of results" :value="$school->setting('fee_clearance_rule')"
                    :options="['full' => 'Full results', 'partial' => 'Partial (grades only, no report card PDF)', 'none' => 'Nothing until fees are cleared']" />
            </div>
        </x-card>

        <x-primary-button>Save</x-primary-button>
    </form>
</x-page>
