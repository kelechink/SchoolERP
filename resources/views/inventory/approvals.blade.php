@php($m = fn ($k) => \App\Support\Money::format($k))
@php($canApprove = auth()->user()->can('inventory.approve'))
<x-page title="Approvals and store cash">
    @include('inventory._nav')
    <x-card title="Waiting for approval ({{ $pending->count() }})" subtitle="Price changes, refunds, issues to staff and orders parents asked to add to their fees.">
        @forelse ($pending as $r)
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 py-3 text-sm last:border-0">
                <div>
                    <p class="font-medium">{{ \App\Models\InventoryRequest::KINDS[$r->kind] }}</p>
                    <p class="text-gray-700">
                        @switch($r->kind)
                            @case('price') {{ $r->variant->name() }}: price {{ $m($r->payload['old_price_kobo']) }} → {{ $m($r->payload['price_kobo']) }}, cost {{ $m($r->payload['old_cost_kobo']) }} → {{ $m($r->payload['unit_cost_kobo']) }} @break
                            @case('issue') @foreach ($r->payload['lines'] as $l){{ \App\Models\ItemVariant::find($l['variant'])?->name() }} × {{ $l['quantity'] }}@if (! $loop->last), @endif @endforeach to {{ $r->department?->name ?? $r->staff?->fullName() }} @break
                            @case('refund') <a href="{{ route('store.orders.show', $r->order) }}" class="text-indigo-700 underline">{{ $r->order->number }}</a>, {{ $m($r->payload['total_kobo']) }}{{ ($r->payload['returned'] ?? false) ? ', items brought back' : '' }} @break
                            @case('invoice') <a href="{{ route('store.orders.show', $r->order) }}" class="text-indigo-700 underline">{{ $r->order->number }}</a> for {{ $r->order->student?->fullName() }}, {{ $m($r->order->total_kobo) }} @break
                        @endswitch
                    </p>
                    <p class="text-xs text-gray-500">{{ $r->requester?->name }}, {{ $r->created_at->diffForHumans() }}{{ $r->reason ? ' · '.$r->reason : '' }}</p>
                </div>
                @if ($canApprove)
                    <form method="POST" action="{{ route('inventory.approvals.decide', $r) }}" class="flex flex-wrap items-center gap-2">@csrf
                        <input name="note" placeholder="Note (optional)" class="rounded-md border-gray-300 text-sm">
                        <button name="decision" value="approve" class="rounded-md bg-green-700 px-3 py-2 text-xs font-semibold uppercase text-white">Approve</button>
                        <button name="decision" value="decline" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-xs font-semibold uppercase">Decline</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">Nothing waiting.</p>
        @endforelse
    </x-card>

    <x-card title="Store cash to reconcile" subtitle="Payments taken at the store in the last 14 days. Count the cash each storekeeper hands over and enter it; POS and transfers are shown for checking against the bank.">
        @forelse ($cashDays as $d)
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-100 py-3 text-sm last:border-0">
                <p><span class="font-medium">{{ \Carbon\Carbon::parse($d['date'])->format('D j M') }}, {{ $d['user']?->name }}</span><br>
                    Cash {{ $m($d['cash']) }} · POS {{ $m($d['pos']) }} · Transfer {{ $m($d['transfer']) }}</p>
                @if ($canApprove)
                    <form method="POST" action="{{ route('inventory.cash.reconcile') }}" class="flex flex-wrap items-end gap-2">@csrf
                        <input type="hidden" name="for_date" value="{{ $d['date'] }}"><input type="hidden" name="storekeeper_id" value="{{ $d['user']?->id }}">
                        <label class="text-xs">Cash counted (₦)<input name="counted" type="number" step="0.01" min="0" value="{{ $d['cash'] / 100 }}" class="block w-32 rounded-md border-gray-300 text-sm"></label>
                        <input name="notes" placeholder="Notes" class="rounded-md border-gray-300 text-sm">
                        <x-primary-button>Reconcile</x-primary-button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">All store cash is reconciled.</p>
        @endforelse
    </x-card>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="Recent decisions">
            <ul class="divide-y divide-gray-100 text-sm">@forelse ($recent as $r)<li class="py-2">{{ \App\Models\InventoryRequest::KINDS[$r->kind] }} {{ $r->variant?->name() ?? $r->order?->number }}: <span class="{{ $r->status === 'approved' ? 'text-green-700' : 'text-red-700' }}">{{ $r->status }}</span> by {{ $r->decider?->name }}<span class="block text-xs text-gray-500">{{ $r->decided_at?->diffForHumans() }}{{ $r->decision_note ? ' · '.$r->decision_note : '' }}</span></li>@empty<li class="py-2 text-gray-500">None yet.</li>@endforelse</ul>
        </x-card>
        <x-card title="Reconciled days">
            <ul class="divide-y divide-gray-100 text-sm">@forelse ($reconciled as $r)<li class="py-2">{{ $r->for_date->format('D j M') }}, {{ $r->storekeeper?->name }}: expected {{ $m($r->expected_kobo) }}, counted {{ $m($r->counted_kobo) }}
                @if ($r->counted_kobo !== $r->expected_kobo)<span class="text-red-700">({{ $m(abs($r->counted_kobo - $r->expected_kobo)) }} {{ $r->counted_kobo < $r->expected_kobo ? 'short' : 'over' }})</span>@endif
                <span class="block text-xs text-gray-500">by {{ $r->reconciler?->name }}{{ $r->notes ? ' · '.$r->notes : '' }}</span></li>@empty<li class="py-2 text-gray-500">None yet.</li>@endforelse</ul>
        </x-card>
    </div>
</x-page>
