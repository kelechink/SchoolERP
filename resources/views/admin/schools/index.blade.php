<x-app-layout>
    <x-slot name="title">Schools</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Schools</h2>
            <a href="{{ route('admin.schools.create') }}" class="inline-flex items-center px-4 py-2 bg-indigo-700 rounded-md text-xs font-semibold text-white uppercase tracking-widest hover:bg-indigo-800">New school</a>
        </div>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <p class="mb-4 rounded-md bg-green-50 p-3 text-sm text-green-800">{{ session('status') }}</p>
            @endif
            <form method="GET" class="mb-4">
                <x-text-input name="q" :value="request('q')" placeholder="Search name or slug" class="w-full sm:w-80" />
            </form>
            <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500">
                        <tr><th class="p-3">School</th><th class="p-3">Address</th><th class="p-3">Plan</th><th class="p-3">Status</th><th class="p-3 text-right">Users</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($schools as $school)
                            <tr>
                                <td class="p-3"><a class="font-medium text-gray-900 hover:underline" href="{{ route('admin.schools.show', $school) }}">{{ $school->name }}</a></td>
                                <td class="p-3 text-gray-600">{{ $school->platformHost() }}</td>
                                <td class="p-3">{{ config('figureedu.plans.'.$school->plan.'.name') }}</td>
                                <td class="p-3">{{ str_replace('_', ' ', $school->status) }}</td>
                                <td class="p-3 text-right">{{ $school->users_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-3 text-gray-500">No schools yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $schools->links() }}</div>
        </div>
    </div>
</x-app-layout>
