<x-app-layout>
    <x-slot name="title">{{ $user->name }}</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $user->name }}</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <dl class="bg-white shadow-sm rounded-lg divide-y divide-gray-100">
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-sm text-gray-500">Email</dt><dd class="sm:col-span-2">{{ $user->email }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-sm text-gray-500">Phone</dt><dd class="sm:col-span-2">{{ $user->phone ?? '—' }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-sm text-gray-500">Roles</dt><dd class="sm:col-span-2">{{ $user->roles->map(fn ($r) => config('figureedu.school_roles.'.$r->name, $r->name))->join(', ') ?: '—' }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-sm text-gray-500">Status</dt><dd class="sm:col-span-2">{{ $user->is_active ? 'Active' : 'Disabled' }}</dd></div>
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-sm text-gray-500">Last sign-in</dt><dd class="sm:col-span-2">{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</dd></div>
            </dl>
        </div>
    </div>
</x-app-layout>
