<x-page title="Roles" width="max-w-full">
    <x-slot name="actions">
        <x-button-link variant="secondary" :href="route('departments.index')">Departments</x-button-link>
        @can('roles.manage')<x-button-link :href="route('roles.create')">New role</x-button-link>@endcan
    </x-slot>
    <p class="text-sm text-gray-600">What each role can do at {{ $currentSchool->name }}. A person can hold more than one role; give roles from their staff page.@can('roles.manage') Click a role's name to change what it can do.@endcan</p>
    @error('role')<p class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror

    <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
        <table class="min-w-full text-xs">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="p-2 text-left sticky left-0 bg-gray-50">Permission</th>
                    @foreach ($roles as $key => $label)
                        <th class="p-2 whitespace-nowrap">
                            @if (auth()->user()->can('roles.manage') && ! in_array($key, \App\Support\SchoolRoles::LOCKED, true))<a class="text-indigo-700 hover:underline" href="{{ route('roles.edit', $key) }}">{{ $label }}</a>@else{{ $label }}@endif
                            @if ($models[$key]?->is_custom)<span class="block text-[10px] font-normal text-indigo-600">your role</span>@elseif ($models[$key]?->customised)<span class="block text-[10px] font-normal text-amber-600">changed</span>@endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($groups as $group => $permissions)
                    <tr class="bg-gray-100"><th colspan="{{ $roles->count() + 1 }}" class="p-2 text-left text-sm">{{ $group }}</th></tr>
                    @foreach ($permissions as $perm => $text)
                        <tr class="border-t border-gray-100">
                            <td class="p-2 sticky left-0 bg-white">{{ $text }}</td>
                            @foreach ($roles as $key => $label)
                                <td class="p-2 text-center">@if (isset($map[$key][$perm]))<span class="text-green-700" aria-label="yes">✓</span>@else<span class="text-gray-300" aria-label="no">·</span>@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach ($roles as $key => $label)
            <x-card :title="$label" :subtitle="($holders[$key] ?? collect())->count().' people'">
                <ul class="text-sm space-y-1">
                    @forelse (($holders[$key] ?? collect())->take(12) as $u)
                        <li>{{ $u->name }}@if ($u->staff?->department)<span class="text-xs text-gray-500"> · {{ $u->staff->department->name }}</span>@endif</li>
                    @empty
                        <li class="text-gray-500">Nobody yet.</li>
                    @endforelse
                    @if (($holders[$key] ?? collect())->count() > 12)<li class="text-gray-500">and {{ $holders[$key]->count() - 12 }} more</li>@endif
                </ul>
            </x-card>
        @endforeach
    </div>
</x-page>
