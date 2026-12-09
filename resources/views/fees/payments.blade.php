@php($m = fn ($k) => \App\Support\Money::format($k))
<x-page title="Payments" width="max-w-7xl">
    @include('fees._tabs')
    @if ($pendingCount)
        <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-800">{{ $pendingCount }} payment(s) waiting for approval. <a class="underline" href="{{ route('fees.payments', ['status' => 'pending_approval']) }}">Show them</a></p>
    @endif
    <x-card>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-select name="status" label="Status" :options="['successful' => 'Successful', 'pending_approval' => 'Waiting for approval', 'rejected' => 'Rejected']" placeholder="All" :value="request('status')" />
            <x-select name="method" label="Method" :options="$methods" placeholder="Any" :value="request('method')" />
            <x-field name="from" label="From" type="date" :value="request('from')" />
            <x-field name="to" label="To" type="date" :value="request('to')" />
            <x-secondary-button type="submit">Filter</x-secondary-button>
        </form>
    </x-card>
    <x-table :headers="['Date', 'Student', 'Amount', 'Method', 'Recorded by', 'Status', '']">
        @forelse ($payments as $p)
            <tr>
                <td class="p-3 whitespace-nowrap">{{ $p->paid_at?->format('j M Y') }}</td>
                <td class="p-3"><a class="text-indigo-700 hover:underline" href="{{ route('fees.students.show', $p->student) }}">{{ $p->student->fullName() }}</a></td>
                <td class="p-3 text-right">{{ $m($p->amount_kobo) }}</td>
                <td class="p-3">{{ $methods[$p->method] ?? $p->method }}@if ($p->note)<br><span class="text-xs text-gray-500">{{ $p->note }}</span>@endif</td>
                <td class="p-3">{{ $p->recorder?->name ?? 'Online' }}</td>
                <td class="p-3">{{ str_replace('_', ' ', ucfirst($p->status)) }}</td>
                <td class="p-3 whitespace-nowrap">
                    @if ($p->evidence_path)<a class="text-indigo-700 underline text-xs" href="{{ route('fees.payments.evidence', $p) }}" target="_blank">Evidence</a>@endif
                    @if ($p->isSuccessful())<a class="text-indigo-700 underline text-xs" href="{{ route('fees.payments.receipt', $p) }}">{{ $p->receipt_no }}</a>@endif
                    @if ($p->status === 'pending_approval' && auth()->user()->can('payments.approve') && $p->recorded_by !== auth()->id())
                        <form method="POST" action="{{ route('fees.payments.approve', $p) }}" class="inline">@csrf<button class="text-green-700 underline text-xs">Approve</button></form>
                        <form method="POST" action="{{ route('fees.payments.reject', $p) }}" class="inline" onsubmit="const r = prompt('Reason for rejecting?'); if (!r) return false; this.reason.value = r;">@csrf<input type="hidden" name="reason"><button class="text-red-700 underline text-xs">Reject</button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-3 text-gray-500">No payments.</td></tr>
        @endforelse
    </x-table>
    {{ $payments->links() }}
</x-page>
