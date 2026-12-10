<x-page title="Figuraid support" width="max-w-5xl">
    <x-card title="Ask for help" subtitle="Your private room with {{ $contact }}. Urgent problems (cannot log in, payments not posting) are answered within 30 minutes, at any hour; others within 4 working hours.">
        <form method="POST" action="{{ route('support.store') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-2" data-tour="support-form">
            @csrf
            <x-field name="subject" label="What is the problem?" class="sm:col-span-2" />
            <x-select name="category" label="About" :options="\App\Models\SupportTicket::CATEGORIES" placeholder="Choose" />
            <x-select name="priority" label="How urgent" :options="\App\Models\SupportTicket::PRIORITIES" value="normal" />
            <div class="sm:col-span-2">
                <x-input-label for="body" value="Details" />
                <textarea id="body" name="body" rows="4" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>{{ old('body') }}</textarea>
                <x-input-error :messages="$errors->get('body')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="attachment" value="Screenshot (optional)" />
                <input id="attachment" type="file" name="attachment" accept="image/*,application/pdf" class="mt-1 text-sm">
                <x-input-error :messages="$errors->get('attachment')" class="mt-1" />
            </div>
            <div class="sm:col-span-2"><x-primary-button>Send</x-primary-button></div>
        </form>
    </x-card>

    <x-table :headers="['Request', 'Raised by', 'Priority', 'Status', 'Updated']">
        @forelse ($tickets as $t)
            <tr>
                <td class="p-3"><a href="{{ route('support.show', $t) }}" class="text-indigo-700 hover:underline">{{ $t->subject }}</a>
                    <span class="block text-xs text-gray-500">{{ \App\Models\SupportTicket::CATEGORIES[$t->category] ?? $t->category }} · {{ $t->messages_count }} {{ Str::plural('message', $t->messages_count) }}</span></td>
                <td class="p-3">{{ $t->raiser?->name }}</td>
                <td class="p-3">{{ ucfirst($t->priority) }}</td>
                <td class="p-3">{{ ['open' => 'Waiting for Figuraid', 'waiting' => 'Figuraid replied', 'resolved' => 'Solved'][$t->status] }}</td>
                <td class="p-3 text-gray-600">{{ $t->updated_at->diffForHumans() }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No requests yet.</td></tr>
        @endforelse
    </x-table>
    {{ $tickets->links() }}

    <x-card title="Monthly visits">
        @forelse ($visits as $v)
            <div class="border-b border-gray-100 py-3 text-sm last:border-0">
                <p class="font-medium">{{ $v->visited_on->format('j M Y') }} · {{ $v->visitor }}</p>
                <p class="mt-1 whitespace-pre-line text-gray-700">{{ $v->work_done }}</p>
                @if ($v->follow_ups)<p class="mt-1 text-gray-600"><span class="font-medium">Follow-ups:</span> {{ $v->follow_ups }}</p>@endif
                @if ($v->signed_off_at)
                    <p class="mt-1 text-xs text-green-700">Signed off by {{ $v->signer?->name }} on {{ $v->signed_off_at->format('j M Y') }}</p>
                @else
                    <form method="POST" action="{{ route('support.visits.sign', $v) }}" class="mt-2">@csrf<x-secondary-button type="submit">Sign off this visit</x-secondary-button></form>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">No visits recorded yet.</p>
        @endforelse
    </x-card>
</x-page>
