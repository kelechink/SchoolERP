<x-page title="Assistant settings" width="max-w-3xl">
    @include('assistant._nav')
    <x-card>
        <form method="POST" action="{{ route('assistant.settings.update') }}" class="space-y-5">
            @csrf @method('PUT')
            <label class="flex items-center gap-2 font-medium"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($assistant->enabled) class="rounded border-gray-300">
                The assistant is on</label>
            <p class="-mt-3 text-xs text-gray-500">Turning it off stops all its messages straight away, including replies waiting for the end of quiet hours. Parent messages still reach the staff inbox.
                {{ $usingClaude ? 'Answers are written by Claude.' : 'No Claude API key is set, so it gives simple built-in answers.' }}</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="name" label="Assistant name" :value="$assistant->name" />
                <x-select name="tone" label="Tone" :options="\App\Models\AiAssistant::TONES" :value="$assistant->tone" />
            </div>

            <fieldset><legend class="text-sm font-medium">Jobs it does</legend>
                @foreach (\App\Models\AiAssistant::JOBS as $key => $label)
                    <label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="jobs[]" value="{{ $key }}" @checked(in_array($key, $assistant->jobs ?? [])) class="rounded border-gray-300"> {{ $label }}</label>
                @endforeach
            </fieldset>

            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="approve_replies" value="0"><input type="checkbox" name="approve_replies" value="1" @checked($assistant->needsApproval('assistant_reply')) class="rounded border-gray-300">
                Staff approve each WhatsApp reply before it is sent</label>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="quiet_start" label="Quiet hours start" type="time" :value="$quiet['start']" />
                <x-field name="quiet_end" label="Quiet hours end" type="time" :value="$quiet['end']" help="No WhatsApp messages go out in these hours; they wait until the end." />
                <x-field name="monthly_message_cap" label="Monthly WhatsApp message cap" type="number" :value="$assistant->monthly_message_cap" help="{{ $usedThisMonth }} used this month. Above the cap, replies stay in the portal chat only." />
                <x-field name="rate_limit_per_hour" label="Messages answered per number per hour" type="number" :value="$assistant->rate_limit_per_hour" help="Stops message flooding." />
                <x-field name="whatsapp_phone_number_id" label="School WhatsApp number ID (optional)" :value="$assistant->whatsapp_phone_number_id" help="Only for a number on the FigureEdu WhatsApp account. To connect a number on your own Meta account, use Messages → WhatsApp number." />
            </div>
            <x-primary-button>Save settings</x-primary-button>
        </form>
    </x-card>
</x-page>
