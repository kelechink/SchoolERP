<x-page title="Communication" width="max-w-6xl">
    @include('messages._tabs')
    <p class="text-sm text-gray-600">Last 30 days: {{ $stats['sent'] ?? 0 }} sent, {{ $stats['queued'] ?? 0 }} waiting, {{ $stats['failed'] ?? 0 }} failed, {{ $stats['skipped'] ?? 0 }} skipped (opted out).</p>
    <x-card>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-select name="kind" label="Type" :options="['absence' => 'Absence alerts', 'fee_reminder' => 'Fee reminders', 'receipt' => 'Receipts', 'results' => 'Results', 'broadcast' => 'Broadcasts', 'assignment' => 'Assignments', 'otp' => 'Login codes']" placeholder="All" :value="request('kind')" />
            <x-select name="status" label="Status" :options="['queued' => 'Waiting', 'sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Skipped']" placeholder="All" :value="request('status')" />
            <x-field name="q" label="Phone" :value="request('q')" />
            <x-secondary-button type="submit">Filter</x-secondary-button>
        </form>
    </x-card>
    <x-table :headers="['When', 'To', 'Type', 'Message', 'Status']">
        @forelse ($messages as $msg)
            <tr>
                <td class="p-3 whitespace-nowrap text-xs">{{ $msg->created_at->timezone(config('figureedu.timezone'))->format('j M H:i') }}</td>
                <td class="p-3 whitespace-nowrap">{{ \App\Support\Phone::local($msg->to) }}<br><span class="text-xs text-gray-500">{{ $msg->guardian?->name }}</span></td>
                <td class="p-3">{{ str_replace('_', ' ', $msg->kind) }}</td>
                <td class="p-3 text-xs max-w-md">{{ $msg->kind === 'otp' ? 'Login code (hidden)' : \Illuminate\Support\Str::limit($msg->body, 140) }}</td>
                <td class="p-3 text-xs">{{ ucfirst($msg->status) }}{{ $msg->status === 'sent' ? ' by '.$msg->channel : '' }}
                    @if ($msg->status === 'queued' && $msg->send_after?->isFuture())<br>after {{ $msg->send_after->timezone(config('figureedu.timezone'))->format('H:i') }}@endif
                    @if ($msg->error)<br><span class="text-red-700">{{ $msg->error }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="5" class="p-3 text-gray-500">No messages yet.</td></tr>
        @endforelse
    </x-table>
    {{ $messages->links() }}
</x-page>
