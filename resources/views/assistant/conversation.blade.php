<x-page title="{{ $conversation->displayName() }}" width="max-w-5xl">
    <x-slot name="actions"><x-button-link href="{{ route('assistant.inbox') }}" variant="secondary">Back to inbox</x-button-link></x-slot>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-4">
            <x-card title="Conversation" subtitle="Everything the parent, the assistant and staff said, with the tools the assistant used and the sources it quoted.">
                <ol class="space-y-3">
                    @foreach ($messages as $m)
                        <li class="rounded-md p-3 text-sm {{ ['parent' => 'bg-gray-50', 'assistant' => 'bg-indigo-50', 'staff' => 'bg-amber-50'][$m->role] }}">
                            <p class="text-xs text-gray-600"><span class="font-medium">{{ $m->role === 'parent' ? $conversation->displayName() : ($m->role === 'staff' ? ($m->user?->name ?? 'Staff') : 'Assistant') }}</span>
                                · {{ $m->created_at->setTimezone(config('figureedu.timezone'))->format('j M, g:ia') }} · {{ $m->channel === 'whatsapp' ? 'WhatsApp' : 'Portal' }}
                                @if ($m->status !== 'delivered') · <span class="font-medium">{{ str_replace('_', ' ', $m->status) }}</span>@endif
                                @if ($m->outbound?->send_after && $m->outbound->status === 'queued') (held for quiet hours until {{ $m->outbound->send_after->setTimezone(config('figureedu.timezone'))->format('g:ia') }})@endif
                                @if ($m->meta['error'] ?? null) · {{ $m->meta['error'] }}@endif</p>
                            <p class="mt-1 whitespace-pre-line">{{ $m->body }}</p>
                            @foreach ($calls[$m->id] ?? [] as $call)
                                <details class="mt-2 text-xs"><summary class="cursor-pointer {{ $call->is_error ? 'text-red-700' : 'text-gray-600' }}">Tool: {{ $call->tool }}{{ $call->is_error ? ' (refused)' : '' }}</summary>
                                    <pre class="mt-1 overflow-x-auto whitespace-pre-wrap rounded bg-white p-2">{{ json_encode(['input' => $call->input, 'output' => $call->output], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></details>
                            @endforeach
                            @if (! empty($m->meta['sources']))
                                <p class="mt-2 text-xs text-gray-600">Sources: {{ collect($m->meta['sources'])->pluck('title')->implode('; ') }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </x-card>
            <x-card title="Reply as {{ auth()->user()->name }}">
                <form method="POST" action="{{ route('assistant.conversations.reply', $conversation) }}" class="space-y-3">
                    @csrf
                    <x-field name="body" label="Message" type="textarea" />
                    <p class="text-xs text-gray-500">Goes by {{ $conversation->channel === 'whatsapp' ? 'WhatsApp (held until morning during quiet hours)' : 'the parent portal chat' }}.</p>
                    <x-primary-button>Send reply</x-primary-button>
                </form>
            </x-card>
        </div>
        <div class="space-y-4">
            <x-card title="Parent">
                <p class="text-sm">{{ $conversation->guardian?->name ?? 'Not a registered parent' }}<br><span class="text-gray-600">{{ $conversation->phone }}</span></p>
                @if ($conversation->guardian)
                    <ul class="mt-2 text-sm">@foreach ($conversation->guardian->students as $s)<li>@can('students.view')<a class="text-indigo-700 underline" href="{{ route('students.show', $s) }}">{{ $s->fullName() }}</a>@else{{ $s->fullName() }}@endcan</li>@endforeach</ul>
                @endif
            </x-card>
            <x-card title="Handovers">
                @forelse ($conversation->tickets->sortByDesc('id') as $t)
                    <div class="border-b border-gray-100 py-2 text-sm last:border-0">
                        <p><span class="font-medium">{{ \App\Models\HandoverTicket::CATEGORIES[$t->category] }}</span> → {{ str_replace('_', ' ', $t->assigned_role) }} · {{ $t->status }}</p>
                        <p class="text-gray-600">{{ $t->summary }}</p>
                        @if ($t->status === 'open')
                            <form method="POST" action="{{ route('assistant.tickets.resolve', $t) }}" class="mt-2">@csrf<x-secondary-button type="submit">Close handover</x-secondary-button></form>
                        @else
                            <p class="text-xs text-gray-500">Closed by {{ $t->resolver?->name }} {{ $t->resolved_at?->diffForHumans() }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-500">The assistant is handling this parent.</p>
                @endforelse
            </x-card>
        </div>
    </div>
</x-page>
