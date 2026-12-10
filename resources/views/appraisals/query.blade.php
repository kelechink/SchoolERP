<x-page :title="\App\Models\StaffQuery::KINDS[$query->kind].': '.$query->subject" width="max-w-3xl">
    <x-card>
        <p class="text-sm text-gray-500">To {{ $query->staff->fullName() }} · from {{ $query->issuer?->name ?? 'the school' }} · {{ $query->created_at->format('j M Y') }}</p>
        <p class="mt-3 whitespace-pre-line text-sm">{{ $query->details }}</p>
    </x-card>
    @if ($query->kind === 'query')
        <x-card title="Response">
            @if ($query->responded_at)
                <p class="whitespace-pre-line text-sm">{{ $query->response }}</p>
                <p class="mt-2 text-xs text-gray-500">Sent {{ $query->responded_at->format('j M Y, g:ia') }}</p>
            @elseif ($isMine)
                <form method="POST" action="{{ route('queries.respond', $query) }}" class="space-y-3">@csrf
                    <x-field name="response" label="Your written response" type="textarea" required />
                    <x-primary-button>Send response</x-primary-button>
                </form>
            @else
                <p class="text-sm text-gray-500">No response yet.</p>
            @endif
        </x-card>
    @endif
</x-page>
