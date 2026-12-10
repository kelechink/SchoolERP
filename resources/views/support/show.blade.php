<x-page :title="$ticket->subject" width="max-w-3xl">
    <x-slot name="actions"><x-button-link variant="secondary" :href="route('support.index')">All requests</x-button-link></x-slot>
    <p class="text-sm text-gray-600">{{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }} · {{ ucfirst($ticket->priority) }} · raised by {{ $ticket->raiser?->name }}</p>

    @include('support._thread', ['figuraidSide' => false, 'attachmentUrl' => fn ($m) => route('support.attachment', [$ticket, $m->id])])

    <x-card>
        <form method="POST" action="{{ route('support.reply', $ticket) }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <x-input-label for="body" value="Reply" />
            <textarea id="body" name="body" rows="3" class="block w-full border-gray-300 rounded-md shadow-sm" required></textarea>
            <x-input-error :messages="$errors->get('body')" />
            <input type="file" name="attachment" accept="image/*,application/pdf" class="text-sm">
            <div class="flex gap-2">
                <x-primary-button>Send</x-primary-button>
            </div>
        </form>
        @if ($ticket->status !== 'resolved')
            <form method="POST" action="{{ route('support.resolve', $ticket) }}" class="mt-3">@csrf<x-secondary-button type="submit">Mark as solved</x-secondary-button></form>
        @endif
    </x-card>
</x-page>
