<x-page title="Leave" width="max-w-5xl">
    @if ($me)
        <x-card title="Apply for leave">
            <form method="POST" action="{{ route('leave.store') }}" class="grid sm:grid-cols-4 gap-3 items-end">
                @csrf
                <x-select name="type" label="Type" :options="\App\Models\LeaveRequest::TYPES" />
                <x-field name="starts_on" label="From" type="date" required />
                <x-field name="ends_on" label="To" type="date" required />
                <x-primary-button>Apply</x-primary-button>
                <x-field name="reason" label="Reason" class="sm:col-span-4" />
            </form>
        </x-card>
        <x-card title="My requests">
            <ul class="text-sm divide-y">
                @forelse ($mine as $l)
                    <li class="py-2 flex flex-wrap justify-between gap-2">
                        <span>{{ \App\Models\LeaveRequest::TYPES[$l->type] }}: {{ $l->starts_on->format('j M') }} – {{ $l->ends_on->format('j M Y') }} ({{ $l->days() }} working days)</span>
                        <span>{{ ucfirst($l->status) }}@if ($l->decision_note): {{ $l->decision_note }}@endif
                            @if (in_array($l->status, ['pending', 'approved']) && $l->starts_on->isFuture())
                                <form method="POST" action="{{ route('leave.cancel', $l) }}" class="inline">@csrf<button class="underline text-xs ml-2">Cancel</button></form>
                            @endif
                        </span>
                    </li>
                @empty <li class="py-2 text-gray-500">None yet.</li> @endforelse
            </ul>
        </x-card>
    @endif

    @if ($toDecide->isNotEmpty())
        <x-card title="Waiting for your decision">
            @foreach ($toDecide as $l)
                <div class="py-3 border-b last:border-0 text-sm">
                    <p><strong>{{ $l->staff->fullName() }}</strong> ({{ $l->staff->department?->name ?? 'no department' }}) · {{ \App\Models\LeaveRequest::TYPES[$l->type] }} · {{ $l->starts_on->format('j M') }} – {{ $l->ends_on->format('j M Y') }} ({{ $l->days() }} days)</p>
                    @if ($l->reason)<p class="text-gray-600">{{ $l->reason }}</p>@endif
                    <form method="POST" action="{{ route('leave.decide', $l) }}" class="mt-2 flex flex-wrap gap-2 items-center">
                        @csrf
                        <input name="note" placeholder="Note (optional)" aria-label="Note" class="border-gray-300 rounded-md text-sm">
                        <button name="decision" value="approved" class="px-3 py-1.5 rounded bg-green-600 text-white text-xs">Approve</button>
                        <button name="decision" value="declined" class="px-3 py-1.5 rounded bg-red-600 text-white text-xs">Decline</button>
                    </form>
                </div>
            @endforeach
        </x-card>
    @endif

    @if ($upcoming->isNotEmpty())
        <x-card title="Approved leave (current and coming)">
            <ul class="text-sm">@foreach ($upcoming as $l)<li>{{ $l->staff->fullName() }}: {{ $l->starts_on->format('j M') }} – {{ $l->ends_on->format('j M') }}</li>@endforeach</ul>
        </x-card>
    @endif
</x-page>
