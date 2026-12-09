<x-app-layout>
    <x-slot name="title">Audit log</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Audit log</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm rounded-lg divide-y divide-gray-100">
                @forelse ($entries as $entry)
                    <div class="p-4 text-sm">
                        <div class="flex justify-between gap-4">
                            <p class="text-gray-900">{{ $entry->description }}
                                <span class="text-gray-500">· {{ class_basename($entry->subject_type) }}</span>
                            </p>
                            <time class="text-gray-500 whitespace-nowrap" datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->format('j M Y, H:i') }}</time>
                        </div>
                        <p class="mt-1 text-gray-500">
                            By {{ $entry->causer?->name ?? 'System' }}@if ($entry->ip_address) from {{ $entry->ip_address }}@endif
                        </p>
                    </div>
                @empty
                    <p class="p-4 text-sm text-gray-500">Nothing logged yet.</p>
                @endforelse
            </div>
            <div class="mt-4">{{ $entries->links() }}</div>
        </div>
    </div>
</x-app-layout>
