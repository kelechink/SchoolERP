<x-app-layout>
    <x-slot name="title">Schools</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Schools</h2>
            <a href="{{ route('admin.schools.create') }}" class="btn btn-primary">New school</a>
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
                        <tr><th class="p-3">School</th><th class="p-3">Plan and add-ons</th><th class="p-3 text-right">Students</th><th class="p-3">Renewal</th><th class="p-3">Health</th><th class="p-3">Account manager</th><th class="p-3">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($schools as $school)
                            <tr>
                                @php($r = $rows[$school->id])
                                <td class="p-3"><a class="font-medium text-gray-900 hover:underline" href="{{ route('admin.schools.show', $school) }}">{{ $school->name }}</a><div class="text-xs text-gray-500">{{ $school->platformHost() }} · {{ $school->users_count }} users</div></td>
                                <td class="p-3">{{ config('figureedu.plans.'.$school->plan.'.name') }}@if ($school->is_founding) <span class="text-xs text-gray-500">founding</span>@endif<div class="text-xs text-gray-500">{{ $r['addons'] ? implode(', ', $r['addons']) : 'No add-ons' }}</div></td>
                                <td class="p-3 text-right tabular-nums">{{ number_format($r['students']) }}</td>
                                <td class="p-3 whitespace-nowrap {{ $r['renews_on']?->isPast() ? 'text-red-700' : ($r['renews_on']?->lte(today()->addDays(60)) ? 'text-amber-700' : '') }}">{{ $r['renews_on']?->format('j M Y') ?? '—' }}</td>
                                <td class="p-3"><span class="inline-flex min-w-10 justify-center rounded-full px-2 py-0.5 text-xs font-semibold {{ $r['health'] >= 70 ? 'bg-green-100 text-green-800' : ($r['health'] >= 45 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}" title="Health score out of 100">{{ $r['health'] }}</span></td>
                                <td class="p-3">{{ $school->accountManager?->name ?? '—' }}</td>
                                <td class="p-3">{{ str_replace('_', ' ', $school->status) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-3 text-gray-500">No schools yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $schools->links() }}</div>
        </div>
    </div>
</x-app-layout>
