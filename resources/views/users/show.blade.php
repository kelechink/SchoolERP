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
                <div class="p-4 sm:grid sm:grid-cols-3"><dt class="text-sm text-gray-500">Two-step sign-in</dt><dd class="sm:col-span-2 flex flex-wrap items-center justify-between gap-2">
                    {{ $user->two_factor_confirmed_at ? 'On since '.$user->two_factor_confirmed_at->format('j M Y') : 'Off' }}
                    @if ($user->two_factor_confirmed_at && auth()->user()->can('users.manage') && auth()->id() !== $user->id)
                        <form method="POST" action="{{ route('users.reset-two-factor', $user) }}" data-confirm="Reset two-step sign-in for {{ $user->name }}? Only do this after checking who is asking, in person or by phone.">@csrf<button class="text-xs font-medium text-red-700 hover:underline">Reset (lost phone)</button></form>
                    @endif
                </dd></div>
            </dl>
            @if (session('status'))<p class="mt-4 rounded-md bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</p>@endif
        </div>
    </div>
</x-app-layout>
