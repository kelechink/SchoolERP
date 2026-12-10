<x-page title="New broadcast" width="max-w-3xl">
    @include('messages._tabs')
    <x-card subtitle="One message to every parent phone in the group (each number once). Sent by WhatsApp with SMS as backup, and held during quiet hours.">
        <form method="POST" action="{{ route('messages.broadcast') }}" class="space-y-4" x-data="{ count: null, body: '', async check(a) { const r = await fetch('{{ route('messages.preview') }}?audience=' + encodeURIComponent(a), { headers: { Accept: 'application/json' } }); this.count = (await r.json()).count; } }">
            @csrf
            <x-select name="audience" label="Send to" :options="$audiences" placeholder="Choose…" required @change="check($event.target.value)" />
            <p class="text-sm text-gray-600" x-show="count !== null" x-text="count + ' recipient(s)'"></p>
            <x-select name="channel" label="Send by" :options="['whatsapp' => 'WhatsApp (SMS if it fails)', 'sms' => 'SMS (WhatsApp if it fails)']" />
            <div>
                <x-field name="body" label="Message" type="textarea" maxlength="900" required x-model="body" />
                <p class="text-xs text-gray-500" x-text="body.length + ' characters' + (body.length > 160 ? ' (' + Math.ceil(body.length / 153) + ' SMS pages)' : '')"></p>
            </div>
            <x-primary-button onclick="return confirm('Send this message now?')">Send</x-primary-button>
        </form>
    </x-card>
</x-page>
