<x-page title="Parent messages" width="max-w-6xl">
    @include('assistant._nav')

    @unless ($assistant->enabled)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-900">The assistant is off, so parent messages wait here for staff.
            @can('assistant.manage')<a href="{{ route('assistant.settings') }}" class="underline">Turn it on</a>@endcan</p>
    @endunless

    @if ($summary)
        <x-card title="Morning summary" subtitle="{{ $summary->for_date->format('l j F') }}" data-tour="morning-summary">
            <p class="whitespace-pre-line text-sm text-gray-800">{{ $summary->body }}</p>
        </x-card>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="Handed over to staff ({{ $tickets->count() }})" subtitle="Complaints, disputes and questions the assistant passed on. Reply, then close the handover." data-tour="handovers">
            @forelse ($tickets as $t)
                <a href="{{ route('assistant.conversations.show', $t->conversation) }}" class="block border-b border-gray-100 py-2 text-sm last:border-0 hover:bg-gray-50">
                    <span class="font-medium">{{ $t->conversation->displayName() }}</span>
                    <span class="ml-1 rounded bg-gray-100 px-1.5 text-xs">{{ \App\Models\HandoverTicket::CATEGORIES[$t->category] }} · {{ str_replace('_', ' ', $t->assigned_role) }}</span>
                    <span class="block text-gray-600">{{ Str::limit($t->summary, 140) }}</span>
                    <span class="text-xs text-gray-500">{{ $t->created_at->diffForHumans() }}</span>
                </a>
            @empty
                <p class="text-sm text-gray-500">Nothing waiting for you.</p>
            @endforelse
        </x-card>

        <x-card title="Replies waiting for approval ({{ $pending->count() }})" subtitle="The school has asked to check assistant replies before they go out on WhatsApp.">
            @forelse ($pending as $p)
                <form method="POST" action="{{ route('assistant.messages.approve', $p) }}" class="border-b border-gray-100 py-3 last:border-0 space-y-2">
                    @csrf
                    <p class="text-sm font-medium">To {{ $p->conversation->displayName() }} · <a class="text-indigo-700 underline" href="{{ route('assistant.conversations.show', $p->conversation) }}">see conversation</a></p>
                    <textarea name="body" rows="3" class="w-full rounded-md border-gray-300 text-sm">{{ $p->body }}</textarea>
                    <div class="flex gap-2"><x-primary-button name="decision" value="send">Approve and send</x-primary-button>
                        <x-secondary-button type="submit" name="decision" value="discard">Discard</x-secondary-button></div>
                </form>
            @empty
                <p class="text-sm text-gray-500">None.</p>
            @endforelse
        </x-card>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-3">
            <form method="GET" class="flex gap-2"><input name="q" value="{{ request('q') }}" placeholder="Search by parent or phone" class="flex-1 rounded-md border-gray-300 text-sm"><x-secondary-button type="submit">Search</x-secondary-button></form>
            <x-table :headers="['Parent', 'Last message', 'Channel', 'With']">
                @forelse ($conversations as $c)
                    <tr class="{{ $c->isUnread() ? 'font-semibold' : '' }}">
                        <td class="p-3"><a href="{{ route('assistant.conversations.show', $c) }}" class="text-indigo-700 hover:underline">{{ $c->displayName() }}</a>
                            @unless ($c->guardian_id)<span class="block text-xs font-normal text-gray-500">Not a registered parent</span>@endunless</td>
                        <td class="p-3 text-gray-600">{{ $c->last_message_at?->diffForHumans() }}</td>
                        <td class="p-3">{{ $c->channel === 'whatsapp' ? 'WhatsApp' : 'Portal' }}</td>
                        <td class="p-3">{{ $c->status === 'staff' ? 'Staff' : 'Assistant' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-3 text-gray-500">No conversations yet.</td></tr>
                @endforelse
            </x-table>
            {{ $conversations->links() }}
        </div>
        <div class="space-y-6">
            <x-card title="Promises to pay">
                @forelse ($promises as $pp)
                    <p class="border-b border-gray-100 py-2 text-sm last:border-0">{{ $pp->student->first_name }} {{ $pp->student->last_name }}
                        <span class="block text-gray-600">{{ $pp->amount_kobo ? \App\Support\Money::format($pp->amount_kobo) : 'Full balance' }} by {{ $pp->promised_on->format('j M') }} · {{ $pp->guardian->name }}</span></p>
                @empty
                    <p class="text-sm text-gray-500">None open.</p>
                @endforelse
            </x-card>
            @can('assistant.manage')
                <x-card title="Questions it could not answer">
                    <p class="text-sm">{{ $gaps }} open. <a href="{{ route('assistant.knowledge') }}#gaps" class="text-indigo-700 underline">Answer them</a> to teach the assistant.</p>
                </x-card>
            @endcan
        </div>
    </div>
</x-page>
