<x-page :title="$ticket->school->name.': '.$ticket->subject" width="max-w-3xl">
    <x-slot name="actions"><x-button-link variant="secondary" :href="route('admin.support.index')">All tickets</x-button-link></x-slot>
    <p class="text-sm text-gray-600">{{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }} · {{ ucfirst($ticket->priority) }} · {{ ucfirst($ticket->status) }} · opened {{ $ticket->created_at->timezone(config('figureedu.timezone'))->format('j M, H:i') }}</p>
    @include('support._thread', ['figuraidSide' => true, 'attachmentUrl' => fn ($m) => route('admin.support.attachment', [$ticket->ulid, $m->id])])
    <x-card>
        <form method="POST" action="{{ route('admin.support.reply', $ticket->ulid) }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <x-input-label for="body" value="Reply as Figuraid" />
            <textarea id="body" name="body" rows="3" class="block w-full border-gray-300 rounded-md shadow-sm" required></textarea>
            <input type="file" name="attachment" accept="image/*,application/pdf" class="text-sm">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="resolve" value="1" class="rounded border-gray-300"> Mark as solved</label>
            <x-primary-button>Send</x-primary-button>
        </form>
    </x-card>
</x-page>
