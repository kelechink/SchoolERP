<x-page :title="$role ? 'Role: '.$label : 'New role'" width="max-w-4xl">
    <form method="POST" action="{{ $role ? route('roles.update', $role->name) : route('roles.store') }}" class="space-y-6">@csrf
        @if ($role) @method('PUT') @endif
        <x-card>
            @if (! $role || $role->is_custom)
                <x-field name="label" label="Role name" :value="$label" required help="For example: Vice principal (academics), Exams officer, Head of nursery." />
            @else
                <p class="text-sm text-gray-700">You are changing a built-in role. Your changes are kept when FigureEdu is updated; use "Back to default" to undo them.</p>
            @endif
            <x-input-error :messages="$errors->get('permissions')" class="mt-1" />
        </x-card>

        @foreach ($groups as $group => $permissions)
            <x-card :title="$group">
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($permissions as $perm => $text)
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="permissions[]" value="{{ $perm }}" @checked(in_array($perm, old('permissions', $granted), true)) class="mt-0.5 rounded border-gray-300 text-indigo-600">
                            <span>{{ $text }}@if (isset($defaults) && $defaults !== null && in_array($perm, $defaults, true) !== in_array($perm, $granted, true))<span class="ms-1 text-xs text-amber-600">(changed from default)</span>@endif</span>
                        </label>
                    @endforeach
                </div>
            </x-card>
        @endforeach
        <p class="text-xs text-gray-500">Changing school settings, managing roles and downloading all school data stay with the proprietor.</p>
        <div class="flex flex-wrap gap-3"><x-primary-button>{{ $role ? 'Save role' : 'Create role' }}</x-primary-button>
            <x-button-link variant="secondary" :href="route('roles.index')">Cancel</x-button-link></div>
    </form>

    @if ($role && ! $role->is_custom && $role->customised)
        <form method="POST" action="{{ route('roles.reset', $role->name) }}" data-confirm="Put {{ $label }} back to FigureEdu's default?">@csrf
            <x-secondary-button type="submit">Back to default</x-secondary-button>
        </form>
    @endif
    @if ($role && $role->is_custom)
        <form method="POST" action="{{ route('roles.destroy', $role->name) }}" data-confirm="Delete the role {{ $label }}?">@csrf @method('DELETE')
            <x-danger-button>Delete role</x-danger-button>
        </form>
    @endif
</x-page>
