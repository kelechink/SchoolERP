@php($field = 'mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500')
<div class="grid gap-4 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <x-input-label for="name" value="School name" />
        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $school->name)" required />
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="slug" value="Subdomain" />
        <div class="mt-1 flex items-center gap-1">
            <x-text-input id="slug" name="slug" class="block w-full" :value="old('slug', $school->slug)" required />
            <span class="text-sm text-gray-500 whitespace-nowrap">.{{ config('figureedu.domain') }}</span>
        </div>
        <x-input-error :messages="$errors->get('slug')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="plan" value="Plan" />
        <select id="plan" name="plan" class="{{ $field }}">
            @foreach (config('figureedu.plans') as $key => $plan)
                <option value="{{ $key }}" @selected(old('plan', $school->plan) === $key)>{{ $plan['name'] }} (₦{{ number_format($plan['price_per_student_kobo'] / 100) }} per student per term)</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('plan')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="account_manager_id" value="Account manager" />
        <select id="account_manager_id" name="account_manager_id" class="{{ $field }}">
            <option value="">Not assigned</option>
            @foreach (\App\Models\User::where('is_platform_admin', true)->whereNull('school_id')->orderBy('name')->get() as $admin)
                <option value="{{ $admin->id }}" @selected((int) old('account_manager_id', $school->account_manager_id) === $admin->id)>{{ $admin->name }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('account_manager_id')" class="mt-2" />
    </div>
    @if ($school->exists)
        <div>
            <x-input-label for="school_group_id" value="Campus group" />
            <select id="school_group_id" name="school_group_id" class="{{ $field }}">
                <option value="">Single campus</option>
                @foreach (\App\Models\SchoolGroup::orderBy('name')->get() as $g)
                    <option value="{{ $g->id }}" @selected((int) old('school_group_id', $school->school_group_id) === $g->id)>{{ $g->name }}</option>
                @endforeach
            </select>
            <x-text-input name="new_group" class="mt-2 block w-full" placeholder="…or start a new group, e.g. Greenfield Schools" :value="old('new_group')" />
            <x-input-error :messages="$errors->get('school_group_id')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="campus_name" value="Campus name" />
            <x-text-input id="campus_name" name="campus_name" class="mt-1 block w-full" placeholder="e.g. Lekki campus" :value="old('campus_name', $school->campus_name)" />
            <p class="mt-1 text-xs text-gray-500">Shown in the campus switcher. Leave blank to use the school name.</p>
        </div>
    @endif
    <div>
        <x-input-label for="email" value="School email" />
        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $school->email)" />
        <x-input-error :messages="$errors->get('email')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="phone" value="School phone" />
        <x-text-input id="phone" name="phone" class="mt-1 block w-full" :value="old('phone', $school->phone)" />
        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
    </div>
    <div class="sm:col-span-2">
        <x-input-label for="address" value="Address" />
        <x-text-input id="address" name="address" class="mt-1 block w-full" :value="old('address', $school->address)" />
    </div>
    <div>
        <x-input-label for="primary_colour" value="Primary colour" />
        <input id="primary_colour" name="primary_colour" type="color" class="mt-1 h-10 w-20" value="{{ old('primary_colour', $school->primary_colour) }}">
        <x-input-error :messages="$errors->get('primary_colour')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="secondary_colour" value="Secondary colour" />
        <input id="secondary_colour" name="secondary_colour" type="color" class="mt-1 h-10 w-20" value="{{ old('secondary_colour', $school->secondary_colour) }}">
        <x-input-error :messages="$errors->get('secondary_colour')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="setup_fee_status" value="Setup fee" />
        <select id="setup_fee_status" name="setup_fee_status" class="{{ $field }}">
            @foreach (['unpaid' => 'Unpaid', 'paid' => 'Paid', 'waived' => 'Waived'] as $key => $label)
                <option value="{{ $key }}" @selected(old('setup_fee_status', $school->setup_fee_status) === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex items-end">
        <label class="inline-flex items-center gap-2">
            <input type="checkbox" name="is_founding" value="1" class="rounded border-gray-300" @checked(old('is_founding', $school->is_founding))>
            <span class="text-sm text-gray-700">Founding school</span>
        </label>
    </div>
</div>
