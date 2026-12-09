<x-app-layout>
    <x-slot name="title">Users</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Users</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="GET" class="mb-4">
                <x-text-input name="q" :value="request('q')" placeholder="Search name or email" class="w-full sm:w-80" />
            </form>

            <div class="bg-white shadow-sm rounded-lg divide-y divide-gray-100">
                @forelse ($users as $user)
                    <a href="{{ route('users.show', $user) }}" class="flex items-center justify-between p-4 hover:bg-gray-50">
                        <div>
                            <p class="font-medium text-gray-900">{{ $user->name }}</p>
                            <p class="text-sm text-gray-500">{{ $user->email }}</p>
                        </div>
                        <p class="text-xs text-gray-500 text-right">
                            {{ $user->roles->map(fn ($r) => config('figureedu.school_roles.'.$r->name, $r->name))->join(', ') }}
                        </p>
                    </a>
                @empty
                    <p class="p-4 text-sm text-gray-500">No users found.</p>
                @endforelse
            </div>

            <div class="mt-4">{{ $users->links() }}</div>
        </div>
    </div>
</x-app-layout>
